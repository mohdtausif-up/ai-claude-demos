/**
 * Main-thread conversions that need a real <canvas> through pdf.js: PDF → JPG/PNG
 * and grayscale rasterisation. (pdf.js renders in its own worker, so the UI
 * stays responsive; only the canvas read-back happens here.) Image files →
 * PDF-ready bytes also lives here, since WebP/GIF/BMP need the browser's decoders.
 */
import { zipSync } from 'fflate';
import { PDFDocument } from 'pdf-lib';
import { PdfError } from './errors';
import type { OutputFile } from './jobTypes';
import { sniffImageKind } from './imagesToPdf';
import { openPdfBytes } from './pdfjsSetup';

const MAX_CANVAS_PIXELS = 32_000_000;

export type ImageFormat = 'png' | 'jpeg';

export interface RenderImagesOptions {
  /** Zero-based page indices, in output order. */
  pages: number[];
  format: ImageFormat;
  dpi: number;
  /** JPEG quality 0.1..1. */
  quality?: number;
  baseName: string;
  onProgress?: (fraction: number, detail: string) => void;
  isCancelled?: () => boolean;
}

function canvasToBytes(canvas: HTMLCanvasElement, mime: string, quality?: number): Promise<Uint8Array> {
  return new Promise((resolve, reject) =>
    canvas.toBlob(
      (blob) => (blob ? blob.arrayBuffer().then((b) => resolve(new Uint8Array(b)), reject) : reject(new PdfError('build-failed', 'The browser could not encode a page image.'))),
      mime,
      quality,
    ),
  );
}

/** Pixel size of a page at `dpi`, scaled down if it would exceed the browser's canvas limits. */
export function pixelScale(widthPt: number, heightPt: number, dpi: number): number {
  const scale = dpi / 72;
  const pixels = widthPt * heightPt * scale * scale;
  return pixels > MAX_CANVAS_PIXELS ? scale * Math.sqrt(MAX_CANVAS_PIXELS / pixels) : scale;
}

/** Renders the chosen pages to PNG/JPEG files — one file, or a ZIP when there are several. */
export async function renderPagesToImages(bytes: Uint8Array, opts: RenderImagesOptions): Promise<OutputFile> {
  const task = openPdfBytes(bytes);
  try {
    const doc = await task.promise.catch(() => {
      throw new PdfError('corrupt', 'This PDF could not be rendered.');
    });
    const ext = opts.format === 'png' ? 'png' : 'jpg';
    const mime = opts.format === 'png' ? 'image/png' : 'image/jpeg';
    const width = String(opts.pages.length).length;
    const files: Record<string, Uint8Array> = {};

    for (const [n, pageIndex] of opts.pages.entries()) {
      if (opts.isCancelled?.()) throw new PdfError('cancelled', 'Cancelled.');
      opts.onProgress?.(n / opts.pages.length, `Page ${n + 1} of ${opts.pages.length}`);
      const page = await doc.getPage(pageIndex + 1);
      const unit = page.getViewport({ scale: 1 });
      const viewport = page.getViewport({ scale: pixelScale(unit.width, unit.height, opts.dpi) });
      const canvas = document.createElement('canvas');
      canvas.width = Math.ceil(viewport.width);
      canvas.height = Math.ceil(viewport.height);
      await page.render({ canvas, viewport, background: '#ffffff' }).promise;
      const name = `${opts.baseName}-page-${String(pageIndex + 1).padStart(width, '0')}.${ext}`;
      files[name] = await canvasToBytes(canvas, mime, opts.format === 'jpeg' ? (opts.quality ?? 0.92) : undefined);
      canvas.width = canvas.height = 0;
      page.cleanup();
    }
    opts.onProgress?.(1, 'Done');

    const names = Object.keys(files);
    if (names.length === 1) return { name: names[0], bytes: files[names[0]], mime };
    // Already-compressed images: store, don't deflate again.
    const zip = zipSync(Object.fromEntries(names.map((n) => [n, [files[n], { level: 0 }] as [Uint8Array, { level: 0 }]])));
    return { name: `${opts.baseName}-images.zip`, bytes: zip, mime: 'application/zip' };
  } finally {
    await task.destroy().catch(() => undefined);
  }
}

/**
 * Rebuilds the PDF with every page rasterised to a grayscale JPEG. This is a
 * lossy, flattening operation — text stops being selectable and vector
 * crispness is lost (PRD §5.3) — so callers must warn before using it.
 */
export async function rasterizeToGrayscale(
  bytes: Uint8Array,
  opts: { dpi?: number; quality?: number; onProgress?: (fraction: number) => void; isCancelled?: () => boolean } = {},
): Promise<Uint8Array> {
  const dpi = opts.dpi ?? 150;
  const task = openPdfBytes(bytes);
  try {
    const doc = await task.promise.catch(() => {
      throw new PdfError('corrupt', 'This PDF could not be rendered.');
    });
    const out = await PDFDocument.create();
    out.setProducer('ClientPDF');
    out.setCreator('ClientPDF (in-browser)');
    for (let i = 0; i < doc.numPages; i++) {
      if (opts.isCancelled?.()) throw new PdfError('cancelled', 'Cancelled.');
      const page = await doc.getPage(i + 1);
      const unit = page.getViewport({ scale: 1 });
      const viewport = page.getViewport({ scale: pixelScale(unit.width, unit.height, dpi) });
      const canvas = document.createElement('canvas');
      canvas.width = Math.ceil(viewport.width);
      canvas.height = Math.ceil(viewport.height);
      await page.render({ canvas, viewport, background: '#ffffff' }).promise;

      // Desaturate in place (BT.601 luma) — avoids depending on canvas filter support.
      const ctx = canvas.getContext('2d')!;
      const image = ctx.getImageData(0, 0, canvas.width, canvas.height);
      const px = image.data;
      for (let p = 0; p < px.length; p += 4) {
        const y = px[p] * 0.299 + px[p + 1] * 0.587 + px[p + 2] * 0.114;
        px[p] = px[p + 1] = px[p + 2] = y;
      }
      ctx.putImageData(image, 0, 0);

      const jpeg = await canvasToBytes(canvas, 'image/jpeg', opts.quality ?? 0.85);
      const embedded = await out.embedJpg(jpeg);
      // Keep the original page's size in points (its rotated, visible box), not the pixel size.
      out.addPage([unit.width, unit.height]).drawImage(embedded, { x: 0, y: 0, width: unit.width, height: unit.height });
      canvas.width = canvas.height = 0;
      page.cleanup();
      opts.onProgress?.((i + 1) / doc.numPages);
    }
    return await out.save({ useObjectStreams: true });
  } finally {
    await task.destroy().catch(() => undefined);
  }
}

/**
 * Turns an image file into bytes pdf-lib can embed. JPEG and PNG pass through
 * untouched; other formats the browser can decode (WebP, GIF, BMP…) are
 * re-encoded to PNG via a canvas. EXIF orientation of passed-through JPEGs
 * is not applied (pdf-lib embeds the raw stream).
 */
export async function imageFileToEmbeddable(file: File): Promise<{ bytes: Uint8Array; name: string }> {
  const bytes = new Uint8Array(await file.arrayBuffer());
  if (sniffImageKind(bytes)) return { bytes, name: file.name };
  let bitmap: ImageBitmap;
  try {
    bitmap = await createImageBitmap(file);
  } catch {
    throw new PdfError('not-pdf', `${file.name} is not a supported image or PDF.`);
  }
  try {
    const canvas = document.createElement('canvas');
    canvas.width = bitmap.width;
    canvas.height = bitmap.height;
    canvas.getContext('2d')!.drawImage(bitmap, 0, 0);
    return { bytes: await canvasToBytes(canvas, 'image/png'), name: file.name };
  } finally {
    bitmap.close();
  }
}
