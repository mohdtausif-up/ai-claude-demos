/**
 * JPG/PNG → PDF. Pure pdf-lib so it runs under Node tests; formats pdf-lib
 * can't embed natively (WebP, GIF, BMP…) are converted to PNG by the caller
 * first (see lib/imageFiles.ts).
 */
import { PDFDocument } from 'pdf-lib';
import { PdfError } from './errors';

export type ImageKind = 'jpeg' | 'png';

/** Detects JPEG/PNG from magic bytes, since file names and MIME types lie. */
export function sniffImageKind(bytes: Uint8Array): ImageKind | null {
  if (bytes.length > 3 && bytes[0] === 0xff && bytes[1] === 0xd8 && bytes[2] === 0xff) return 'jpeg';
  if (bytes.length > 8 && bytes[0] === 0x89 && bytes[1] === 0x50 && bytes[2] === 0x4e && bytes[3] === 0x47) return 'png';
  return null;
}

/** Images larger than A4 are scaled down to fit it; smaller ones keep a 96-dpi natural size. */
const MAX_LONG = 842;
const MAX_SHORT = 595;

export function pageSizeForImage(pixelWidth: number, pixelHeight: number): { width: number; height: number } {
  let width = pixelWidth * 0.75;
  let height = pixelHeight * 0.75;
  const long = Math.max(width, height);
  const short = Math.min(width, height);
  const scale = Math.min(1, MAX_LONG / long, MAX_SHORT / short);
  width *= scale;
  height *= scale;
  return { width: Math.max(1, width), height: Math.max(1, height) };
}

/** Builds a PDF with one page per image, each page sized to its image. */
export async function imagesToPdf(images: { bytes: Uint8Array; name: string }[]): Promise<Uint8Array> {
  if (images.length === 0) throw new PdfError('empty', 'No images were provided.');
  const doc = await PDFDocument.create();
  doc.setProducer('ClientPDF');
  doc.setCreator('ClientPDF (in-browser)');
  for (const image of images) {
    const kind = sniffImageKind(image.bytes);
    if (!kind) throw new PdfError('not-pdf', `${image.name} is not a supported image (JPG or PNG).`);
    let embedded;
    try {
      embedded = kind === 'jpeg' ? await doc.embedJpg(image.bytes) : await doc.embedPng(image.bytes);
    } catch {
      throw new PdfError('corrupt', `${image.name} appears to be damaged and couldn't be read.`);
    }
    const size = pageSizeForImage(embedded.width, embedded.height);
    doc.addPage([size.width, size.height]).drawImage(embedded, { x: 0, y: 0, ...size });
  }
  return doc.save({ useObjectStreams: true });
}
