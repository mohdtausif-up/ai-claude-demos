/**
 * Drives Tesseract.js (which runs its own Web Worker + WASM) over a PDF:
 * renders each page to a canvas with pdf.js, recognises it, and maps each
 * word's pixel box back into PDF user space for ocrText.ts to embed.
 *
 * The Tesseract worker script, WASM cores and language packs are all served
 * from this app's own static files (public/tesseract, copied by
 * scripts/copy-pdfjs-assets.mjs) — nothing is fetched from a CDN, so the page
 * image never leaves the browser and OCR works offline.
 */
import { createWorker, type Worker as TesseractWorker } from 'tesseract.js';
import { PdfError } from './errors';
import type { OcrWord } from './ocrText';
import { openPdfBytes, type pdfjs } from './pdfjsSetup';

export interface OcrLanguage {
  code: string;
  label: string;
}

/** Latin-script packs only: the text layer is embedded in Helvetica (see ocrText.ts). */
export const OCR_LANGUAGES: OcrLanguage[] = [
  { code: 'eng', label: 'English' },
  { code: 'deu', label: 'German' },
  { code: 'fra', label: 'French' },
  { code: 'spa', label: 'Spanish' },
];

/** Target resolution for recognition; higher is slower with diminishing returns. */
const OCR_DPI = 300;
const MAX_CANVAS_PIXELS = 16_000_000;
/** Words Tesseract itself is this unsure about are almost always noise. */
const MIN_CONFIDENCE = 25;
/** A page with at least this many characters of real text is treated as already searchable. */
const TEXT_PAGE_MIN_CHARS = 20;

export interface OcrOptions {
  /** Tesseract language codes; several are combined (e.g. ['eng', 'deu']). */
  languages: string[];
  /** Zero-based page indices to process. */
  pages: number[];
  /** Skip pages that already carry real text. */
  skipPagesWithText: boolean;
  onProgress?: (fraction: number, detail: string) => void;
  /** Polled between steps; once it returns true the run stops with a 'cancelled' error. */
  isCancelled?: () => boolean;
}

export interface OcrResult {
  wordsByPage: Record<number, OcrWord[]>;
  pagesRecognized: number;
  pagesSkipped: number;
  wordCount: number;
}

function assetUrl(path: string): string {
  return new URL(`tesseract/${path}`, document.baseURI).href;
}

async function pageHasText(page: pdfjs.PDFPageProxy): Promise<boolean> {
  const content = await page.getTextContent();
  let chars = 0;
  for (const item of content.items) {
    if ('str' in item) chars += item.str.trim().length;
    if (chars >= TEXT_PAGE_MIN_CHARS) return true;
  }
  return false;
}

interface TessWord {
  text: string;
  confidence: number;
  bbox: { x0: number; y0: number; x1: number; y1: number };
}

function collectWords(blocks: unknown): TessWord[] {
  const words: TessWord[] = [];
  for (const block of (blocks ?? []) as { paragraphs?: { lines?: { words?: TessWord[] }[] }[] }[]) {
    for (const paragraph of block.paragraphs ?? []) {
      for (const line of paragraph.lines ?? []) words.push(...(line.words ?? []));
    }
  }
  return words;
}

export async function ocrDocument(bytes: Uint8Array, opts: OcrOptions): Promise<OcrResult> {
  const task = openPdfBytes(bytes);
  let worker: TesseractWorker | null = null;
  const checkCancelled = () => {
    if (opts.isCancelled?.()) throw new PdfError('cancelled', 'Cancelled.');
  };

  try {
    const doc = await task.promise.catch(() => {
      throw new PdfError('corrupt', 'This PDF could not be read for text recognition.');
    });

    opts.onProgress?.(0, 'Loading text recognition engine…');
    try {
      worker = await createWorker(opts.languages.length === 1 ? opts.languages[0] : opts.languages, 1, {
        workerPath: assetUrl('worker.min.js'),
        corePath: assetUrl('core'),
        langPath: assetUrl('lang'),
        gzip: true,
        cacheMethod: 'none',
        // Load the worker straight from our own URL instead of wrapping it in a blob: URL.
        workerBlobURL: false,
      });
    } catch {
      throw new PdfError('unknown', 'The text recognition engine could not be loaded.');
    }
    checkCancelled();

    const wordsByPage: Record<number, OcrWord[]> = {};
    let recognized = 0;
    let skipped = 0;
    let wordCount = 0;

    for (const [n, pageIndex] of opts.pages.entries()) {
      checkCancelled();
      const page = await doc.getPage(pageIndex + 1);
      const label = `Page ${n + 1} of ${opts.pages.length}`;
      opts.onProgress?.(n / opts.pages.length, label);

      if (opts.skipPagesWithText && (await pageHasText(page))) {
        skipped++;
        page.cleanup();
        continue;
      }

      const unit = page.getViewport({ scale: 1 });
      let scale = OCR_DPI / 72;
      const pixels = unit.width * unit.height * scale * scale;
      if (pixels > MAX_CANVAS_PIXELS) scale *= Math.sqrt(MAX_CANVAS_PIXELS / pixels);
      const viewport = page.getViewport({ scale });

      const canvas = document.createElement('canvas');
      canvas.width = Math.ceil(viewport.width);
      canvas.height = Math.ceil(viewport.height);
      await page.render({ canvas, viewport, background: '#ffffff' }).promise;
      checkCancelled();

      const { data } = await worker.recognize(canvas, {}, { blocks: true });
      checkCancelled();

      const words: OcrWord[] = [];
      for (const w of collectWords(data.blocks)) {
        if (w.confidence < MIN_CONFIDENCE || !w.text.trim()) continue;
        const heightPx = w.bbox.y1 - w.bbox.y0;
        // Baseline sits a little above the box bottom (descenders); invisible text, so approximate is fine.
        const baselineY = w.bbox.y1 - heightPx * 0.18;
        const [x0, y0] = viewport.convertToPdfPoint(w.bbox.x0, baselineY);
        const [x1, y1] = viewport.convertToPdfPoint(w.bbox.x1, baselineY);
        const width = Math.hypot(x1 - x0, y1 - y0);
        words.push({ text: w.text, x: x0, y: y0, angle: Math.atan2(y1 - y0, x1 - x0), width, height: heightPx / scale });
      }
      wordsByPage[pageIndex] = words;
      wordCount += words.length;
      recognized++;
      page.cleanup();
      canvas.width = canvas.height = 0; // release the bitmap promptly
    }
    opts.onProgress?.(1, 'Done');
    return { wordsByPage, pagesRecognized: recognized, pagesSkipped: skipped, wordCount };
  } finally {
    await worker?.terminate().catch(() => undefined);
    await task.destroy().catch(() => undefined);
  }
}
