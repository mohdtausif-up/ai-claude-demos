/**
 * Browser/worker implementation of pdfImage.ts's ImageCodec, on top of
 * createImageBitmap + OffscreenCanvas (available in Web Workers, so image
 * recompression never touches the main thread).
 */
import { PdfError } from './errors';
import type { EncodedJpeg, ImageCodec, RgbaImage } from './pdfImage';

function offscreen(width: number, height: number): OffscreenCanvas {
  if (typeof OffscreenCanvas === 'undefined') {
    throw new PdfError('unknown', "This browser can't re-encode images in the background (OffscreenCanvas is unavailable).");
  }
  return new OffscreenCanvas(width, height);
}

export const canvasCodec: ImageCodec = {
  async decodeJpeg(bytes: Uint8Array): Promise<RgbaImage> {
    const bitmap = await createImageBitmap(new Blob([bytes as Uint8Array<ArrayBuffer>], { type: 'image/jpeg' }), { imageOrientation: 'none' });
    try {
      const canvas = offscreen(bitmap.width, bitmap.height);
      const ctx = canvas.getContext('2d')!;
      ctx.drawImage(bitmap, 0, 0);
      const { data } = ctx.getImageData(0, 0, bitmap.width, bitmap.height);
      return { width: bitmap.width, height: bitmap.height, data };
    } finally {
      bitmap.close();
    }
  },

  async encodeJpeg(img, opts): Promise<EncodedJpeg> {
    const full = offscreen(img.width, img.height);
    const fullCtx = full.getContext('2d')!;
    fullCtx.putImageData(new ImageData(new Uint8ClampedArray(img.data), img.width, img.height), 0, 0);

    const longest = Math.max(img.width, img.height);
    const scale = opts.maxDimension && longest > opts.maxDimension ? opts.maxDimension / longest : 1;
    const width = Math.max(1, Math.round(img.width * scale));
    const height = Math.max(1, Math.round(img.height * scale));

    // JPEG has no alpha — composite onto white so transparent areas don't turn black.
    const out = offscreen(width, height);
    const ctx = out.getContext('2d')!;
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, width, height);
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(full, 0, 0, width, height);
    const blob = await out.convertToBlob({ type: 'image/jpeg', quality: opts.quality });
    return { bytes: new Uint8Array(await blob.arrayBuffer()), width, height };
  },
};
