/**
 * Embeds an invisible, searchable text layer into a PDF from OCR results.
 *
 * Pure pdf-lib (no DOM) so it runs in the Web Worker and in Node tests. Each
 * recognised word is drawn with text render mode 3 ("invisible") in Helvetica,
 * squeezed horizontally (Tz) so its extent matches the word's pixel box — that
 * is what makes selection/search highlights line up with the scanned glyphs.
 *
 * Only characters Helvetica's WinAnsi encoding can represent are embedded
 * (Latin scripts — all bundled OCR languages); anything else becomes "?".
 * That's a real limit for non-Latin languages, so those aren't offered.
 */
import {
  beginText,
  endText,
  PDFDocument,
  popGraphicsState,
  pushGraphicsState,
  setCharacterSqueeze,
  setFontAndSize,
  setTextMatrix,
  setTextRenderingMode,
  showText,
  StandardFonts,
  TextRenderingMode,
} from 'pdf-lib';
import { PdfError } from './errors';

/** One recognised word, in PDF user space (points, origin bottom-left of the unrotated page). */
export interface OcrWord {
  text: string;
  /** Baseline-left origin of the word. */
  x: number;
  y: number;
  /** Direction of the baseline in radians (0 = left-to-right on an unrotated page). */
  angle: number;
  /** Length of the word along its baseline, in points. */
  width: number;
  /** Height of the word's box, in points. */
  height: number;
}

export function sanitizeForWinAnsi(text: string, supported: Set<number>): string {
  let out = '';
  for (const ch of text) {
    const code = ch.codePointAt(0)!;
    if (code === 0xa0) out += ' ';
    else if (code < 0x20) continue;
    else out += supported.has(code) ? ch : '?';
  }
  return out;
}

/** Adds the OCR words to the given zero-based page indices; pages not listed are untouched. */
export async function embedOcrText(bytes: Uint8Array, wordsByPage: Record<number, OcrWord[]>): Promise<Uint8Array> {
  let doc: PDFDocument;
  try {
    doc = await PDFDocument.load(bytes, { updateMetadata: false });
  } catch {
    throw new PdfError('corrupt', 'The recognised text could not be added: the PDF could not be read.');
  }
  const font = await doc.embedFont(StandardFonts.Helvetica);
  const supported = new Set(font.getCharacterSet());
  const pages = doc.getPages();

  for (const [indexText, words] of Object.entries(wordsByPage)) {
    const page = pages[Number(indexText)];
    if (!page || words.length === 0) continue;
    const fontKey = page.node.newFontDictionary(font.name, font.ref);
    const ops = [pushGraphicsState(), setTextRenderingMode(TextRenderingMode.Invisible)];

    for (const word of words) {
      const clean = sanitizeForWinAnsi(word.text.trim(), supported);
      if (!clean || /^\?+$/.test(clean) || !(word.width > 0) || !(word.height > 0)) continue;
      const size = Math.max(1, word.height * 0.85);
      const natural = font.widthOfTextAtSize(clean, size);
      const squeeze = natural > 0 ? Math.min(1000, Math.max(5, (word.width / natural) * 100)) : 100;
      // Rounded so a quarter-turn yields clean 0/1 entries, not 6.1e-17 (which PDF number syntax can't express).
      const cos = Math.round(Math.cos(word.angle) * 1e6) / 1e6;
      const sin = Math.round(Math.sin(word.angle) * 1e6) / 1e6;
      ops.push(
        beginText(),
        setFontAndSize(fontKey, size),
        setCharacterSqueeze(squeeze),
        setTextMatrix(cos, sin, -sin, cos, word.x, word.y),
        // The trailing space keeps words separate when the text is copied or searched.
        showText(font.encodeText(`${clean} `)),
        endText(),
      );
    }
    ops.push(popGraphicsState());
    page.pushOperators(...ops);
  }
  return doc.save({ useObjectStreams: true });
}
