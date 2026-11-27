/**
 * Text extraction helpers shared by "PDF → text", "PDF → Word" and "Compare".
 * The pure parts (grouping pdf.js text items into lines) live here and are
 * unit-tested; the pdf.js-driven loop is in extractPageLines().
 */
import type { PDFDocumentProxy } from 'pdfjs-dist';

export interface RawTextItem {
  str: string;
  /** pdf.js text matrix: [a, b, c, d, e, f] — e,f is the baseline origin. */
  transform: number[];
  width: number;
  hasEOL?: boolean;
}

export interface TextLine {
  text: string;
  /** Left edge and baseline of the line, in PDF points. */
  x: number;
  y: number;
  /** Approximate font size, from the text matrix. */
  fontSize: number;
}

/**
 * Groups pdf.js text items into lines. Items are taken in content-stream order
 * (which is reading order for most documents): a new line starts when the
 * baseline moves by more than half the font size, and a space is inserted
 * between items that are visibly apart but carry no space themselves.
 */
export function itemsToLines(items: RawTextItem[]): TextLine[] {
  const lines: (TextLine & { endX: number; fontSizeSum: number; count: number })[] = [];
  let current: (typeof lines)[number] | null = null;

  for (const item of items) {
    if (item.str === '' && !item.hasEOL) continue;
    const [a, b, , , x, y] = item.transform;
    const fontSize = Math.hypot(a, b) || 1;
    const sameLine = current !== null && Math.abs(y - current.y) <= fontSize * 0.5;

    if (!sameLine) {
      if (item.str.trim() === '') {
        current = null;
        continue;
      }
      current = { text: item.str, x, y, fontSize, endX: x + item.width, fontSizeSum: fontSize, count: 1 };
      lines.push(current);
    } else if (current) {
      const gap = x - current.endX;
      const needsSpace = gap > fontSize * 0.15 && !current.text.endsWith(' ') && !item.str.startsWith(' ');
      current.text += (needsSpace ? ' ' : '') + item.str;
      current.endX = Math.max(current.endX, x + item.width);
      current.fontSizeSum += fontSize;
      current.count++;
    }
    if (item.hasEOL) current = null;
  }

  return lines
    .map((l) => ({ text: l.text.replace(/\s+$/g, ''), x: l.x, y: l.y, fontSize: l.fontSizeSum / l.count }))
    .filter((l) => l.text.length > 0);
}

/** Extracts the text lines of every requested page (1-based numbers), in order. */
export async function extractPageLines(
  doc: PDFDocumentProxy,
  pageNumbers: number[],
  onProgress?: (fraction: number) => void,
): Promise<TextLine[][]> {
  const result: TextLine[][] = [];
  for (const [i, n] of pageNumbers.entries()) {
    const page = await doc.getPage(n);
    const content = await page.getTextContent();
    const items: RawTextItem[] = [];
    for (const it of content.items) {
      if ('str' in it) items.push({ str: it.str, transform: it.transform, width: it.width, hasEOL: it.hasEOL });
    }
    result.push(itemsToLines(items));
    page.cleanup();
    onProgress?.((i + 1) / pageNumbers.length);
  }
  return result;
}

export function linesToPlainText(pages: TextLine[][], opts: { pageMarkers: boolean }): string {
  return pages
    .map((lines, i) => {
      const body = lines.map((l) => l.text).join('\n');
      return opts.pageMarkers ? `--- Page ${i + 1} ---\n${body}` : body;
    })
    .join('\n\n');
}
