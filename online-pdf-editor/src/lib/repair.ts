/**
 * Best-effort repair of damaged PDFs (PRD §5.9: "limited — not guaranteed").
 *
 * Done with pdf-lib rather than qpdf: the vendored qpdf WASM build compiles
 * C++ exceptions down to plain JS throws, so qpdf's own xref-recovery (which
 * depends on catching them) can never run — any damage just aborts it.
 * pdf-lib's parser reads objects sequentially and ignores the xref table, so
 * it already tolerates a wrong or garbled xref; this module adds the two
 * recoveries it doesn't do itself:
 *
 *  1. a missing/destroyed trailer (truncated download): scan for the /Catalog
 *     object and append a fresh trailer pointing at it;
 *  2. a broken page tree: gather every /Page object and hang them off a new
 *     /Pages node.
 *
 * Then the whole file is re-saved, which writes a clean cross-reference
 * table. What can't be recovered (no catalog in sight, files whose objects live
 * inside lost object streams, encrypted data) fails with a clear error.
 */
import { PDFDict, PDFDocument, PDFName, PDFNumber, PDFPageTree, type PDFObject, type PDFRef } from 'pdf-lib';
import { PdfError } from './errors';
import { hasPdfHeader } from './pdfBuild';

const TOO_DAMAGED = 'Too much of this file is damaged to repair — no pages could be recovered.';
const LOAD = { updateMetadata: false, throwOnInvalidObject: false, ignoreEncryption: true } as const;

/** Appends a trailer that points at the first /Catalog object found in the file's text. */
function withReconstructedTrailer(bytes: Uint8Array): Uint8Array | null {
  const text = new TextDecoder('latin1').decode(bytes);
  let rootNumber: string | null = null;
  let largest = 0;
  for (const m of text.matchAll(/(?:^|[\r\n\s])(\d+)\s+(\d+)\s+obj\b/g)) largest = Math.max(largest, Number(m[1]));
  for (const m of text.matchAll(/(\d+)\s+\d+\s+obj\s*<<(?:(?!endobj)[\s\S])*?\/Type\s*\/Catalog\b/g)) {
    rootNumber = m[1];
    break;
  }
  if (!rootNumber) return null;
  const tail = new TextEncoder().encode(`\ntrailer\n<< /Size ${largest + 1} /Root ${rootNumber} 0 R >>\nstartxref\n0\n%%EOF\n`);
  const out = new Uint8Array(bytes.length + tail.length);
  out.set(bytes);
  out.set(tail, bytes.length);
  return out;
}

function pageDicts(doc: PDFDocument): { ref: PDFRef; dict: PDFDict }[] {
  const found: { ref: PDFRef; dict: PDFDict }[] = [];
  for (const [ref, obj] of doc.context.enumerateIndirectObjects()) {
    if (obj instanceof PDFDict && obj.get(PDFName.of('Type')) === PDFName.of('Page')) found.push({ ref, dict: obj });
  }
  return found.sort((a, b) => a.ref.objectNumber - b.ref.objectNumber);
}

/** Replaces the document's page tree with a flat /Pages node listing every /Page object found. */
function rebuildPageTree(doc: PDFDocument): number {
  const pages = pageDicts(doc);
  if (pages.length === 0) return 0;
  const { context } = doc;
  // Must be a real PDFPageTree (not a plain dict) or pdf-lib can't traverse it.
  const tree = PDFPageTree.fromMapWithContext(
    new Map<PDFName, PDFObject>([
      [PDFName.of('Type'), PDFName.of('Pages')],
      [PDFName.of('Kids'), context.obj(pages.map((p) => p.ref))],
      [PDFName.of('Count'), PDFNumber.of(pages.length)],
    ]),
    context,
  );
  const pagesRef = context.register(tree);
  for (const { dict } of pages) dict.set(PDFName.of('Parent'), pagesRef);
  doc.catalog.set(PDFName.of('Pages'), pagesRef);
  return pages.length;
}

function pageCountOrZero(doc: PDFDocument): number {
  try {
    return doc.getPageCount();
  } catch {
    return 0;
  }
}

/** Returns a rewritten, readable copy of `bytes`, or throws a PdfError('build-failed') if nothing usable could be recovered. */
export async function repairPdf(bytes: Uint8Array): Promise<Uint8Array> {
  if (!hasPdfHeader(bytes)) throw new PdfError('not-pdf', "This file doesn't look like a PDF, so it can't be repaired.");

  let doc: PDFDocument | null = null;
  try {
    doc = await PDFDocument.load(bytes, LOAD);
  } catch {
    const patched = withReconstructedTrailer(bytes);
    if (patched) {
      try {
        doc = await PDFDocument.load(patched, LOAD);
      } catch {
        doc = null;
      }
    }
  }
  if (!doc) throw new PdfError('build-failed', TOO_DAMAGED);
  if (doc.isEncrypted) throw new PdfError('encrypted', 'This PDF is password-protected; open it with its password first.');

  if (pageCountOrZero(doc) === 0) {
    if (rebuildPageTree(doc) === 0) throw new PdfError('build-failed', TOO_DAMAGED);
    // pdf-lib memoises its page list; a document it already failed to walk needs a fresh load of what we just fixed.
    doc = await PDFDocument.load(await doc.save(), LOAD);
    if (pageCountOrZero(doc) === 0) throw new PdfError('build-failed', TOO_DAMAGED);
  }

  try {
    return await doc.save({ useObjectStreams: true });
  } catch {
    throw new PdfError('build-failed', 'The recovered pages could not be written back out.');
  }
}
