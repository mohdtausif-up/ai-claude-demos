/**
 * Conversion exports. Each one builds the current document exactly like a
 * normal Download (so annotations, design settings and redactions are
 * included), then converts those final bytes.
 */
import { zipSync } from 'fflate';
import { baseName, downloadFile } from '../../lib/download';
import { linesToDocx } from '../../lib/docxExport';
import { isCancelled, PdfError } from '../../lib/errors';
import { openPdfBytes } from '../../lib/pdfjsSetup';
import { renderPagesToImages, type ImageFormat } from '../../lib/pdfConvert';
import { extractPageLines, linesToPlainText, type TextLine } from '../../lib/pdfText';
import { useDocumentStore } from '../../store/documentStore';
import { useUiStore } from '../../store/uiStore';
import { buildFinalDocumentBytes, reportError } from '../organize/actions';

const ui = () => useUiStore.getState();

/** Runs `fn` with the document's final bytes under the progress overlay, with a cancel flag. */
async function withFinalBytes(
  label: string,
  outputName: string,
  fn: (bytes: Uint8Array, ctl: { isCancelled: () => boolean; progress: (f: number, detail?: string) => void }) => Promise<boolean>,
): Promise<boolean> {
  const { doc } = useDocumentStore.getState();
  if (!doc) return false;
  let cancelled = false;
  try {
    const bytes = await buildFinalDocumentBytes(outputName);
    ui().setJob({ label, progress: 0, cancel: () => (cancelled = true) });
    return await fn(bytes, {
      isCancelled: () => cancelled,
      progress: (progress, detail) => ui().updateJob({ progress, detail }),
    });
  } catch (err) {
    if (isCancelled(err)) ui().toast('info', 'Cancelled.');
    else reportError(err);
    return false;
  } finally {
    ui().setJob(null);
  }
}

export interface ImageExportOptions {
  /** Zero-based page positions. */
  pages: number[];
  format: ImageFormat;
  dpi: number;
  quality: number;
}

export function exportPagesAsImages(opts: ImageExportOptions): Promise<boolean> {
  const base = baseName(useDocumentStore.getState().fileName);
  return withFinalBytes('Rendering pages to images', `${base}.pdf`, async (bytes, ctl) => {
    const file = await renderPagesToImages(bytes, {
      ...opts,
      baseName: base,
      onProgress: (f, detail) => ctl.progress(f, detail),
      isCancelled: ctl.isCancelled,
    });
    downloadFile(file);
    ui().toast('success', `Exported ${opts.pages.length} page${opts.pages.length === 1 ? '' : 's'} as ${opts.format.toUpperCase()}.`);
    return true;
  });
}

async function extractLines(bytes: Uint8Array, pages: number[], ctl: { progress: (f: number) => void; isCancelled: () => boolean }): Promise<TextLine[][]> {
  const task = openPdfBytes(bytes);
  try {
    const doc = await task.promise.catch(() => {
      throw new PdfError('corrupt', 'The text of this PDF could not be read.');
    });
    const lines = await extractPageLines(doc, pages.map((i) => i + 1), ctl.progress);
    if (ctl.isCancelled()) throw new PdfError('cancelled', 'Cancelled.');
    return lines;
  } finally {
    await task.destroy().catch(() => undefined);
  }
}

const NO_TEXT = "No selectable text was found on these pages. If this is a scanned document, run OCR first, then convert it.";

export function exportAsText(opts: { pages: number[]; pageMarkers: boolean }): Promise<boolean> {
  const base = baseName(useDocumentStore.getState().fileName);
  return withFinalBytes('Extracting text', `${base}.pdf`, async (bytes, ctl) => {
    const pages = await extractLines(bytes, opts.pages, ctl);
    if (pages.every((p) => p.length === 0)) {
      ui().toast('error', NO_TEXT);
      return false;
    }
    const text = linesToPlainText(pages, { pageMarkers: opts.pageMarkers });
    downloadFile({ name: `${base}.txt`, bytes: new TextEncoder().encode(text), mime: 'text/plain;charset=utf-8' });
    ui().toast('success', 'Text exported.');
    return true;
  });
}

export function exportAsDocx(opts: { pages: number[] }): Promise<boolean> {
  const base = baseName(useDocumentStore.getState().fileName);
  return withFinalBytes('Creating Word document', `${base}.pdf`, async (bytes, ctl) => {
    const pages = await extractLines(bytes, opts.pages, ctl);
    if (pages.every((p) => p.length === 0)) {
      ui().toast('error', NO_TEXT);
      return false;
    }
    ctl.progress(0.9, 'Writing .docx…');
    const docx = await linesToDocx(pages, base);
    downloadFile({
      name: `${base}.docx`,
      bytes: docx,
      mime: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    });
    ui().toast('info', 'Word export is best-effort: text only, layout, images and tables are not preserved.');
    return true;
  });
}

/** Zips already-built output files (used by multi-file exports elsewhere). */
export function zipFiles(files: { name: string; bytes: Uint8Array }[]): Uint8Array {
  return zipSync(Object.fromEntries(files.map((f) => [f.name, [f.bytes, { level: 0 }] as [Uint8Array, { level: 0 }]])));
}
