/**
 * Best-effort PDF → Word. Builds a .docx from extracted text lines: lines are
 * regrouped into paragraphs by vertical spacing, unusually large lines become
 * headings, and each PDF page starts on a new Word page. Images, tables,
 * columns, fonts and exact positioning are NOT reproduced (PRD §5.8) — the UI
 * says so, and callers should too.
 */
import { Document, HeadingLevel, Packer, Paragraph, TextRun } from 'docx';
import type { TextLine } from './pdfText';

export interface DocxParagraph {
  text: string;
  heading: 1 | 2 | null;
  /** True for the first paragraph of each PDF page. */
  pageStart: boolean;
}

function median(values: number[]): number {
  if (values.length === 0) return 12;
  const sorted = [...values].sort((a, b) => a - b);
  return sorted[Math.floor(sorted.length / 2)];
}

/** Turns per-page lines into paragraphs (pure — unit-tested without touching docx). */
export function linesToParagraphs(pages: TextLine[][]): DocxParagraph[] {
  const body = median(pages.flat().map((l) => l.fontSize));
  const out: DocxParagraph[] = [];

  for (const lines of pages) {
    let current: { text: string; lastY: number; heading: 1 | 2 | null } | null = null;
    let firstOnPage = true;
    const flush = () => {
      if (!current) return;
      out.push({ text: current.text, heading: current.heading, pageStart: firstOnPage });
      firstOnPage = false;
      current = null;
    };

    for (const line of lines) {
      const ratio = line.fontSize / body;
      const heading: 1 | 2 | null = line.text.length <= 120 ? (ratio >= 1.6 ? 1 : ratio >= 1.25 ? 2 : null) : null;
      // y decreases down the page; a gap well beyond one line height starts a new paragraph.
      const gap: number = current ? (current as { lastY: number }).lastY - line.y : 0;
      const startsNew = !current || heading !== null || (current as { heading: unknown }).heading !== null || gap > line.fontSize * 1.7 || gap < 0;
      if (startsNew) {
        flush();
        current = { text: line.text, lastY: line.y, heading };
      } else if (current) {
        const c = current as { text: string; lastY: number };
        // Re-join words hyphenated across a line break.
        c.text = c.text.endsWith('-') && /^[a-z]/.test(line.text) ? c.text.slice(0, -1) + line.text : `${c.text} ${line.text}`;
        c.lastY = line.y;
      }
    }
    flush();
  }
  return out;
}

export async function linesToDocx(pages: TextLine[][], title: string): Promise<Uint8Array> {
  const paragraphs = linesToParagraphs(pages);
  const children = paragraphs.map(
    (p, i) =>
      new Paragraph({
        heading: p.heading === 1 ? HeadingLevel.HEADING_1 : p.heading === 2 ? HeadingLevel.HEADING_2 : undefined,
        pageBreakBefore: p.pageStart && i > 0,
        spacing: { after: 160 },
        children: [new TextRun(p.text)],
      }),
  );
  const doc = new Document({
    creator: 'ClientPDF',
    title,
    sections: [{ children: children.length > 0 ? children : [new Paragraph('')] }],
  });
  return new Uint8Array(await Packer.toArrayBuffer(doc));
}
