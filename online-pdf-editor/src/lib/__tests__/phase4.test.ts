import { strFromU8, unzipSync } from 'fflate';
import { decodePDFRawStream, PDFArray, PDFDocument, PDFName, PDFRawStream } from 'pdf-lib';
import { describe, expect, it } from 'vitest';
import { diffDocuments, diffPageText, pixelDiff } from '../compare';
import { linesToDocx, linesToParagraphs } from '../docxExport';
import { imagesToPdf, pageSizeForImage, sniffImageKind } from '../imagesToPdf';
import { embedOcrText, sanitizeForWinAnsi, type OcrWord } from '../ocrText';
import { encodePng } from '../pdfImage';
import { itemsToLines, linesToPlainText, type RawTextItem, type TextLine } from '../pdfText';
import { makePdf } from './fixtures';

async function contentOf(bytes: Uint8Array, pageIndex: number): Promise<string> {
  const doc = await PDFDocument.load(bytes);
  const contents = doc.getPages()[pageIndex].node.Contents();
  const streams = contents instanceof PDFArray ? contents.asArray().map((r) => doc.context.lookup(r)) : [contents];
  return streams
    .filter((s): s is PDFRawStream => s instanceof PDFRawStream)
    .map((s) => new TextDecoder('latin1').decode(decodePDFRawStream(s).decode()))
    .join('\n')
    .replace(/<([0-9A-F]+)> Tj/g, (_, hex: string) => `(${hex.match(/../g)!.map((h) => String.fromCharCode(parseInt(h, 16))).join('')}) Tj`);
}

const solidPng = (w: number, h: number) => encodePng({ width: w, height: h, data: new Uint8Array(w * h * 4).fill(200) }, false);

describe('embedOcrText', () => {
  const words: OcrWord[] = [
    { text: 'Hello', x: 50, y: 700, angle: 0, width: 60, height: 14 },
    { text: 'world', x: 120, y: 700, angle: 0, width: 55, height: 14 },
  ];

  it('adds invisible text (render mode 3) with the words, and keeps the existing page content', async () => {
    const original = await makePdf([[612, 792]]);
    const out = await embedOcrText(original, { 0: words });
    const content = await contentOf(out, 0);
    expect(content).toContain('3 Tr');
    expect(content).toContain('Tz');
    expect(content).toMatch(/\(Hello \) Tj/);
    expect(content).toMatch(/\(world \) Tj/);
    expect(content).toContain('Page 1'); // original text still drawn
    expect((await PDFDocument.load(out)).getPageCount()).toBe(1);
  });

  it('only touches the pages it is given', async () => {
    const original = await makePdf([[612, 792], [612, 792]]);
    const out = await embedOcrText(original, { 1: words });
    expect(await contentOf(out, 0)).not.toContain('3 Tr');
    expect(await contentOf(out, 1)).toContain('3 Tr');
  });

  it('rotates the text matrix for words on a rotated baseline', async () => {
    const out = await embedOcrText(await makePdf([[612, 792]]), { 0: [{ ...words[0], angle: Math.PI / 2 }] });
    expect(await contentOf(out, 0)).toMatch(/0 1 -1 0 50 700 Tm/);
  });

  it('skips unusable words and replaces characters Helvetica cannot encode', async () => {
    const out = await embedOcrText(await makePdf([[612, 792]]), {
      0: [
        { ...words[0], text: '日本語' },
        { ...words[0], text: 'ok→go' },
        { ...words[0], text: 'zero', width: 0 },
      ],
    });
    const content = await contentOf(out, 0);
    expect(content).toContain('ok?go');
    expect(content).not.toContain('zero');
    expect(content.match(/Tj/g)).toHaveLength(2); // original page text + the one usable word
  });

  it('sanitizeForWinAnsi keeps accented Latin letters', () => {
    const supported = new Set([...'abcdefghijklmnopqrstuvwxyzé'].map((c) => c.codePointAt(0)!));
    expect(sanitizeForWinAnsi('café', supported)).toBe('café');
  });
});

describe('itemsToLines / linesToPlainText', () => {
  const item = (str: string, x: number, y: number, width = str.length * 5, size = 10, hasEOL = false): RawTextItem => ({
    str,
    transform: [size, 0, 0, size, x, y],
    width,
    hasEOL,
  });

  it('joins items on one baseline, inserting a space for visible gaps only', () => {
    const lines = itemsToLines([item('Hello', 10, 100), item('world', 50, 100), item('!', 75, 100, 5)]);
    expect(lines).toHaveLength(1);
    expect(lines[0].text).toBe('Hello world!');
  });

  it('starts a new line when the baseline moves, and drops blank lines', () => {
    const lines = itemsToLines([item('First', 10, 100), item('Second', 10, 85), item(' ', 10, 70), item('Third', 10, 55)]);
    expect(lines.map((l) => l.text)).toEqual(['First', 'Second', 'Third']);
  });

  it('honours hasEOL even on the same baseline', () => {
    const lines = itemsToLines([item('one', 10, 100, 15, 10, true), item('two', 30, 100)]);
    expect(lines.map((l) => l.text)).toEqual(['one', 'two']);
  });

  it('formats pages with optional markers', () => {
    const pages: TextLine[][] = [[{ text: 'a', x: 0, y: 0, fontSize: 10 }], [{ text: 'b', x: 0, y: 0, fontSize: 10 }]];
    expect(linesToPlainText(pages, { pageMarkers: false })).toBe('a\n\nb');
    expect(linesToPlainText(pages, { pageMarkers: true })).toBe('--- Page 1 ---\na\n\n--- Page 2 ---\nb');
  });
});

describe('docx export', () => {
  const line = (text: string, y: number, fontSize = 10): TextLine => ({ text, x: 50, y, fontSize });

  it('merges close lines into a paragraph, splits on big gaps, and promotes large text to headings', () => {
    const paragraphs = linesToParagraphs([
      [line('Big Title', 700, 20), line('first line of text', 650), line('second line of text', 638), line('New paragraph here', 600)],
    ]);
    expect(paragraphs.map((p) => [p.text, p.heading])).toEqual([
      ['Big Title', 1],
      ['first line of text second line of text', null],
      ['New paragraph here', null],
    ]);
  });

  it('re-joins words hyphenated across lines and marks the first paragraph of each page', () => {
    const paragraphs = linesToParagraphs([[line('an extra-', 700), line('ordinary day', 688)], [line('page two', 700)]]);
    expect(paragraphs[0].text).toBe('an extraordinary day');
    expect(paragraphs.map((p) => p.pageStart)).toEqual([true, true]);
  });

  it('writes a real .docx (zip with word/document.xml) containing the text and a page break', async () => {
    const bytes = await linesToDocx([[line('Alpha paragraph', 700)], [line('Beta paragraph', 700)]], 'Test');
    const files = unzipSync(bytes);
    expect(Object.keys(files)).toContain('word/document.xml');
    const xml = strFromU8(files['word/document.xml']);
    expect(xml).toContain('Alpha paragraph');
    expect(xml).toContain('Beta paragraph');
    expect(xml).toContain('pageBreakBefore');
  });

  it('still produces a valid document for a PDF with no text', async () => {
    const files = unzipSync(await linesToDocx([[]], 'Empty'));
    expect(Object.keys(files)).toContain('word/document.xml');
  });
});

describe('compare', () => {
  it('reports added and removed words', () => {
    const diff = diffPageText('The quick brown fox', 'The slow brown fox jumps');
    expect(diff.changed).toBe(true);
    expect(diff.removed).toBe(1);
    expect(diff.added).toBe(2);
    expect(diff.parts.filter((p) => p.kind === 'removed').map((p) => p.text.trim())).toEqual(['quick']);
  });

  it('treats identical text (modulo whitespace) as unchanged', () => {
    const [page] = diffDocuments(['Same   text\n\n\n\nhere'], ['Same text\n\nhere']);
    expect(page.changed).toBe(false);
  });

  it('pairs pages by number and counts a missing page as fully added or removed', () => {
    const pages = diffDocuments(['one', 'two'], ['one']);
    expect(pages.map((p) => [p.page, p.changed])).toEqual([[1, false], [2, true]]);
    expect(pages[1].removed).toBe(1);
  });

  it('pixelDiff marks only pixels that differ beyond the threshold', () => {
    const a = new Uint8ClampedArray(4 * 4).fill(255);
    const b = new Uint8ClampedArray(a);
    b[4] = 0; // pixel 1: red channel changes a lot
    b[8] = 250; // pixel 2: changes by 5 — below the threshold
    const result = pixelDiff(a, b, 4, 1, 32);
    expect(result.changedPixels).toBe(1);
    expect(result.changedRatio).toBeCloseTo(0.25);
    expect([...result.overlay.slice(4, 8)]).toEqual([220, 30, 30, 255]);
    expect(result.overlay[3]).toBe(255);
  });

  it('pixelDiff rejects undersized buffers', () => {
    expect(() => pixelDiff(new Uint8Array(4), new Uint8Array(4), 2, 2)).toThrow();
  });
});

describe('imagesToPdf', () => {
  it('sniffs formats from content, not names', () => {
    expect(sniffImageKind(solidPng(2, 2))).toBe('png');
    expect(sniffImageKind(new Uint8Array([0xff, 0xd8, 0xff, 0xe0]))).toBe('jpeg');
    expect(sniffImageKind(new Uint8Array([1, 2, 3, 4]))).toBeNull();
  });

  it('makes one page per image, sized to the image', async () => {
    const out = await imagesToPdf([
      { bytes: solidPng(100, 200), name: 'a.png' },
      { bytes: solidPng(300, 100), name: 'b.png' },
    ]);
    const doc = await PDFDocument.load(out);
    expect(doc.getPageCount()).toBe(2);
    const [p1, p2] = doc.getPages().map((p) => p.getSize());
    expect(p1.width).toBeCloseTo(75);
    expect(p1.height).toBeCloseTo(150);
    expect(p2.width).toBeGreaterThan(p2.height);
  });

  it('scales oversized images down to fit an A4 page', () => {
    const size = pageSizeForImage(4000, 3000);
    expect(size.width).toBeLessThanOrEqual(842.01);
    expect(size.height).toBeLessThanOrEqual(595.01);
    expect(size.width / size.height).toBeCloseTo(4 / 3);
  });

  it('embeds the image as an XObject on the page', async () => {
    const out = await imagesToPdf([{ bytes: solidPng(40, 40), name: 'x.png' }]);
    const doc = await PDFDocument.load(out);
    const xobjects = doc.getPages()[0].node.Resources()!.lookup(PDFName.of('XObject'));
    expect(xobjects).toBeDefined();
  });

  it('rejects unsupported and empty input with a clear message', async () => {
    await expect(imagesToPdf([{ bytes: new Uint8Array([1, 2, 3, 4, 5]), name: 'notes.txt' }])).rejects.toThrow(/notes\.txt is not a supported image/);
    await expect(imagesToPdf([])).rejects.toThrow(/No images/);
  });

  it('reports a damaged image instead of crashing', async () => {
    const truncated = solidPng(10, 10).slice(0, 30);
    await expect(imagesToPdf([{ bytes: truncated, name: 'bad.png' }])).rejects.toThrow(/bad\.png/);
  });
});
