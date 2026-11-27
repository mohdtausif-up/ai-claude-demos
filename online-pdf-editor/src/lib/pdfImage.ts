/**
 * Image XObject introspection for "Compress PDF" and "Extract all images".
 *
 * Pure pdf-lib + fflate (no DOM), so it runs in the Web Worker and under Node
 * unit tests. Lossy re-encoding needs a real image codec, which only browsers
 * have — that is injected as an {@link ImageCodec} (see canvasCodec.ts) so the
 * logic here stays testable with a fake.
 *
 * Deliberately supported: DCT (JPEG) streams, and Flate-family streams in
 * DeviceGray / DeviceRGB / ICCBased(1|3) / Indexed colour spaces at 1/2/4/8
 * bits per component. Everything else (CMYK, 16-bit, JBIG2/CCITT scans, JPX
 * for re-encoding, stencil masks, Separation/DeviceN) is *left untouched* and
 * counted as skipped, rather than guessed at.
 */
import { zlibSync } from 'fflate';
import {
  decodePDFRawStream,
  PDFArray,
  PDFDict,
  PDFDocument,
  PDFHexString,
  PDFName,
  PDFNumber,
  PDFRawStream,
  PDFRef,
  PDFString,
  type PDFContext,
  type PDFObject,
} from 'pdf-lib';
import { PdfError } from './errors';

const N = PDFName.of;

export interface RgbaImage {
  width: number;
  height: number;
  /** width*height*4 bytes, RGBA. */
  data: Uint8Array | Uint8ClampedArray;
}

export interface EncodedJpeg {
  bytes: Uint8Array;
  width: number;
  height: number;
}

/** Browser-side image codec, injected so this module has no DOM dependency. */
export interface ImageCodec {
  decodeJpeg(bytes: Uint8Array): Promise<RgbaImage>;
  /** Encodes as JPEG, first scaling down so neither side exceeds `maxDimension` (when set). */
  encodeJpeg(img: RgbaImage, opts: { quality: number; maxDimension: number | null }): Promise<EncodedJpeg>;
}

// ---------------------------------------------------------------------------
// Stream inspection

type ColorSpace =
  | { kind: 'gray' }
  | { kind: 'rgb' }
  | { kind: 'cmyk' }
  | { kind: 'indexed'; base: 'gray' | 'rgb'; hival: number; lookup: Uint8Array };

export interface ImageEntry {
  ref: PDFRef;
  stream: PDFRawStream;
  width: number;
  height: number;
  /** Zero-based page index the image is referenced from, or null if no page resource points at it. */
  pageIndex: number | null;
  /** True if another image uses this one as its /SMask or /Mask (so it's alpha data, not a picture). */
  isMask: boolean;
}

function numberOf(dict: PDFDict, key: string): number | undefined {
  const v = dict.lookup(N(key));
  return v instanceof PDFNumber ? v.asNumber() : undefined;
}

function filterNames(dict: PDFDict): string[] {
  const f = dict.lookup(N('Filter'));
  if (f instanceof PDFName) return [f.decodeText()];
  if (f instanceof PDFArray) {
    return f.asArray().map((x) => {
      const resolved = dict.context.lookup(x);
      return resolved instanceof PDFName ? resolved.decodeText() : '?';
    });
  }
  return [];
}

const DCT = new Set(['DCTDecode', 'DCT']);
const OPAQUE_CODECS = new Set(['DCTDecode', 'DCT', 'JPXDecode', 'CCITTFaxDecode', 'CCF', 'JBIG2Decode']);

function isDct(dict: PDFDict): boolean {
  const f = filterNames(dict);
  return f.length === 1 && DCT.has(f[0]);
}

function isImageStream(obj: PDFObject | undefined): obj is PDFRawStream {
  return obj instanceof PDFRawStream && obj.dict.lookup(N('Subtype')) instanceof PDFName && (obj.dict.lookup(N('Subtype')) as PDFName).decodeText() === 'Image';
}

function streamBytes(stream: PDFRawStream): Uint8Array | null {
  try {
    if (filterNames(stream.dict).length === 0) return stream.contents;
    return decodePDFRawStream(stream).decode();
  } catch {
    return null;
  }
}

function resolveColorSpace(context: PDFContext, raw: PDFObject | undefined, depth = 0): ColorSpace | null {
  if (!raw || depth > 3) return null;
  const obj = context.lookup(raw);
  if (obj instanceof PDFName) {
    switch (obj.decodeText()) {
      case 'DeviceGray':
      case 'G':
      case 'CalGray':
        return { kind: 'gray' };
      case 'DeviceRGB':
      case 'RGB':
      case 'CalRGB':
        return { kind: 'rgb' };
      case 'DeviceCMYK':
      case 'CMYK':
        return { kind: 'cmyk' };
      default:
        return null;
    }
  }
  if (!(obj instanceof PDFArray) || obj.size() === 0) return null;
  const head = obj.lookup(0);
  if (!(head instanceof PDFName)) return null;
  switch (head.decodeText()) {
    case 'ICCBased': {
      const profile = obj.lookup(1);
      const n = profile instanceof PDFRawStream ? numberOf(profile.dict, 'N') : undefined;
      return n === 1 ? { kind: 'gray' } : n === 3 ? { kind: 'rgb' } : n === 4 ? { kind: 'cmyk' } : null;
    }
    case 'CalGray':
      return { kind: 'gray' };
    case 'CalRGB':
      return { kind: 'rgb' };
    case 'Indexed':
    case 'I': {
      const base = resolveColorSpace(context, obj.get(1), depth + 1);
      const hival = obj.lookup(2);
      const table = obj.lookup(3);
      if (!base || (base.kind !== 'gray' && base.kind !== 'rgb') || !(hival instanceof PDFNumber)) return null;
      let lookup: Uint8Array | null = null;
      if (table instanceof PDFString || table instanceof PDFHexString) lookup = table.asBytes();
      else if (table instanceof PDFRawStream) lookup = streamBytes(table);
      return lookup ? { kind: 'indexed', base: base.kind, hival: hival.asNumber(), lookup } : null;
    }
    default:
      return null;
  }
}

/** Lists every image XObject in the document, with the page it's drawn on where that can be determined. */
export function listImages(doc: PDFDocument): ImageEntry[] {
  const context = doc.context;
  const masks = new Set<string>();
  const entries = new Map<string, ImageEntry>();

  for (const [ref, obj] of context.enumerateIndirectObjects()) {
    if (!isImageStream(obj)) continue;
    const width = numberOf(obj.dict, 'Width');
    const height = numberOf(obj.dict, 'Height');
    if (!width || !height) continue;
    entries.set(ref.tag, { ref, stream: obj, width, height, pageIndex: null, isMask: false });
    for (const key of ['SMask', 'Mask']) {
      const target = obj.dict.get(N(key));
      if (target instanceof PDFRef) masks.add(target.tag);
    }
  }
  for (const tag of masks) {
    const e = entries.get(tag);
    if (e) e.isMask = true;
  }

  // Page association: walk each page's XObject resources (and nested forms).
  const visited = new Set<string>();
  const visitResources = (resources: PDFDict | undefined, pageIndex: number) => {
    const xobjects = resources?.lookup(N('XObject'));
    if (!(xobjects instanceof PDFDict)) return;
    for (const [, value] of xobjects.entries()) {
      if (!(value instanceof PDFRef) || visited.has(`${pageIndex}:${value.tag}`)) continue;
      visited.add(`${pageIndex}:${value.tag}`);
      const entry = entries.get(value.tag);
      if (entry) {
        if (entry.pageIndex === null) entry.pageIndex = pageIndex;
        continue;
      }
      const target = context.lookup(value);
      if (target instanceof PDFRawStream && target.dict.lookup(N('Subtype')) === N('Form')) {
        const inner = target.dict.lookup(N('Resources'));
        visitResources(inner instanceof PDFDict ? inner : undefined, pageIndex);
      }
    }
  };
  doc.getPages().forEach((page, i) => {
    try {
      visitResources(page.node.Resources(), i);
    } catch {
      // A damaged resource tree on one page must not stop the rest.
    }
  });

  return [...entries.values()];
}

// ---------------------------------------------------------------------------
// Decoding

/** Decodes a non-DCT image stream to RGBA, or null if its encoding isn't supported. */
export function decodeImageToRgba(context: PDFContext, stream: PDFRawStream): RgbaImage | null {
  const dict = stream.dict;
  const width = numberOf(dict, 'Width');
  const height = numberOf(dict, 'Height');
  if (!width || !height) return null;
  if (filterNames(dict).some((f) => OPAQUE_CODECS.has(f))) return null;
  const imageMask = dict.lookup(N('ImageMask'));
  if (imageMask && imageMask.toString() === 'true') return null;

  const decodeArr = dict.lookup(N('Decode'));
  if (decodeArr instanceof PDFArray && decodeArr.size() >= 2) {
    const a = decodeArr.lookup(0);
    const b = decodeArr.lookup(1);
    if (a instanceof PDFNumber && b instanceof PDFNumber && a.asNumber() > b.asNumber()) return null; // inverted samples
  }

  const cs = resolveColorSpace(context, dict.get(N('ColorSpace')));
  if (!cs || cs.kind === 'cmyk') return null;
  const bpc = numberOf(dict, 'BitsPerComponent') ?? 8;
  if (![1, 2, 4, 8].includes(bpc)) return null;
  const ncomp = cs.kind === 'rgb' ? 3 : 1;

  const raw = streamBytes(stream);
  if (!raw) return null;
  const rowBytes = Math.ceil((width * ncomp * bpc) / 8);
  if (raw.length < rowBytes * height) return null;

  const maxv = (1 << bpc) - 1;
  const out = new Uint8Array(width * height * 4);
  const sample = (row: number, index: number): number => {
    if (bpc === 8) return raw[row * rowBytes + index];
    const bit = index * bpc;
    const byte = raw[row * rowBytes + (bit >> 3)];
    return (byte >> (8 - bpc - (bit & 7))) & maxv;
  };
  const scale = 255 / maxv;
  for (let y = 0; y < height; y++) {
    for (let x = 0; x < width; x++) {
      const o = (y * width + x) * 4;
      if (cs.kind === 'rgb') {
        out[o] = sample(y, x * 3) * scale;
        out[o + 1] = sample(y, x * 3 + 1) * scale;
        out[o + 2] = sample(y, x * 3 + 2) * scale;
      } else if (cs.kind === 'gray') {
        out[o] = out[o + 1] = out[o + 2] = sample(y, x) * scale;
      } else {
        const idx = Math.min(sample(y, x), cs.hival);
        if (cs.base === 'rgb') {
          out[o] = cs.lookup[idx * 3] ?? 0;
          out[o + 1] = cs.lookup[idx * 3 + 1] ?? 0;
          out[o + 2] = cs.lookup[idx * 3 + 2] ?? 0;
        } else {
          out[o] = out[o + 1] = out[o + 2] = cs.lookup[idx] ?? 0;
        }
      }
      out[o + 3] = 255;
    }
  }
  return { width, height, data: out };
}

/** Reads an image's /SMask as an 8-bit alpha plane, resampled (nearest) to the target size. */
function readSoftMask(context: PDFContext, stream: PDFRawStream, width: number, height: number): Uint8Array | null {
  const smask = stream.dict.lookup(N('SMask'));
  if (!(smask instanceof PDFRawStream)) return null;
  const decoded = decodeImageToRgba(context, smask);
  if (!decoded) return null;
  const alpha = new Uint8Array(width * height);
  for (let y = 0; y < height; y++) {
    const sy = Math.min(decoded.height - 1, Math.floor((y * decoded.height) / height));
    for (let x = 0; x < width; x++) {
      const sx = Math.min(decoded.width - 1, Math.floor((x * decoded.width) / width));
      alpha[y * width + x] = decoded.data[(sy * decoded.width + sx) * 4];
    }
  }
  return alpha;
}

// ---------------------------------------------------------------------------
// PNG encoding (pure, so image extraction needs no canvas)

let crcTable: Uint32Array | null = null;
function crc32(bytes: Uint8Array): number {
  if (!crcTable) {
    crcTable = new Uint32Array(256);
    for (let n = 0; n < 256; n++) {
      let c = n;
      for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
      crcTable[n] = c >>> 0;
    }
  }
  let crc = 0xffffffff;
  for (let i = 0; i < bytes.length; i++) crc = crcTable[(crc ^ bytes[i]) & 0xff] ^ (crc >>> 8);
  return (crc ^ 0xffffffff) >>> 0;
}

function pngChunk(type: string, data: Uint8Array): Uint8Array {
  const out = new Uint8Array(12 + data.length);
  const view = new DataView(out.buffer);
  view.setUint32(0, data.length);
  for (let i = 0; i < 4; i++) out[4 + i] = type.charCodeAt(i);
  out.set(data, 8);
  view.setUint32(8 + data.length, crc32(out.subarray(4, 8 + data.length)));
  return out;
}

/** Encodes RGBA pixels as a PNG (8-bit RGB, or RGBA when `withAlpha`). */
export function encodePng(img: RgbaImage, withAlpha: boolean): Uint8Array {
  const { width, height, data } = img;
  const channels = withAlpha ? 4 : 3;
  const stride = width * channels;
  const raw = new Uint8Array((stride + 1) * height);
  for (let y = 0; y < height; y++) {
    const rowStart = y * (stride + 1);
    raw[rowStart] = 0; // filter: none
    for (let x = 0; x < width; x++) {
      const s = (y * width + x) * 4;
      const d = rowStart + 1 + x * channels;
      raw[d] = data[s];
      raw[d + 1] = data[s + 1];
      raw[d + 2] = data[s + 2];
      if (withAlpha) raw[d + 3] = data[s + 3];
    }
  }
  const ihdr = new Uint8Array(13);
  const view = new DataView(ihdr.buffer);
  view.setUint32(0, width);
  view.setUint32(4, height);
  ihdr[8] = 8; // bit depth
  ihdr[9] = withAlpha ? 6 : 2; // colour type
  const parts = [
    new Uint8Array([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
    pngChunk('IHDR', ihdr),
    pngChunk('IDAT', zlibSync(raw)),
    pngChunk('IEND', new Uint8Array(0)),
  ];
  const out = new Uint8Array(parts.reduce((n, p) => n + p.length, 0));
  let offset = 0;
  for (const p of parts) {
    out.set(p, offset);
    offset += p.length;
  }
  return out;
}

// ---------------------------------------------------------------------------
// Extract all images

export interface ExtractedImage {
  name: string;
  bytes: Uint8Array;
  mime: string;
}

export interface ExtractResult {
  images: ExtractedImage[];
  /** Images present in the file that couldn't be exported (unsupported encoding). */
  skipped: number;
}

async function loadPlain(bytes: Uint8Array): Promise<PDFDocument> {
  try {
    return await PDFDocument.load(bytes, { updateMetadata: false, throwOnInvalidObject: false });
  } catch {
    throw new PdfError('corrupt', 'This PDF could not be read.');
  }
}

/** Exports every picture in the PDF: JPEGs byte-for-byte, other supported encodings as PNG. */
export async function extractImages(bytes: Uint8Array): Promise<ExtractResult> {
  const doc = await loadPlain(bytes);
  const entries = listImages(doc).filter((e) => !e.isMask);
  const images: ExtractedImage[] = [];
  const perPageCounter = new Map<string, number>();
  let skipped = 0;

  for (const entry of entries) {
    const prefix = entry.pageIndex === null ? 'image' : `page-${entry.pageIndex + 1}-image`;
    const n = (perPageCounter.get(prefix) ?? 0) + 1;
    const base = `${prefix}-${n}`;
    const dict = entry.stream.dict;
    const filters = filterNames(dict);

    if (isDct(dict)) {
      perPageCounter.set(prefix, n);
      images.push({ name: `${base}.jpg`, bytes: entry.stream.contents, mime: 'image/jpeg' });
      continue;
    }
    if (filters.length === 1 && filters[0] === 'JPXDecode') {
      perPageCounter.set(prefix, n);
      images.push({ name: `${base}.jp2`, bytes: entry.stream.contents, mime: 'image/jp2' });
      continue;
    }
    const decoded = decodeImageToRgba(doc.context, entry.stream);
    if (!decoded) {
      skipped++;
      continue;
    }
    const alpha = readSoftMask(doc.context, entry.stream, decoded.width, decoded.height);
    if (alpha) for (let i = 0; i < alpha.length; i++) decoded.data[i * 4 + 3] = alpha[i];
    perPageCounter.set(prefix, n);
    images.push({ name: `${base}.png`, bytes: encodePng(decoded, alpha !== null), mime: 'image/png' });
  }
  return { images, skipped };
}

// ---------------------------------------------------------------------------
// Compress

export interface CompressOptions {
  /** JPEG quality, 0.1 .. 1. */
  quality: number;
  /** Downscale images whose longest side exceeds this many pixels; null = keep size. */
  maxDimension: number | null;
}

export interface CompressStats {
  imagesFound: number;
  recompressed: number;
  /** Images left alone: unsupported encoding, already small, or re-encoding wouldn't have made them smaller. */
  untouched: number;
  bytesBefore: number;
  bytesAfter: number;
}

/** Images below this many pixels aren't worth re-encoding. */
const MIN_PIXELS = 64 * 64;
/** A re-encode must save at least this fraction of the original stream to be adopted. */
const MIN_SAVING = 0.05;

/**
 * Recompresses embedded images as JPEG at the given quality, optionally
 * downscaling them. An image is only replaced when the result is actually
 * smaller; the PDF's text, fonts and vectors are untouched. Returns the
 * original bytes unchanged if nothing got smaller.
 */
export async function compressPdfImages(
  bytes: Uint8Array,
  opts: CompressOptions,
  codec: ImageCodec,
  onProgress?: (fraction: number) => void,
): Promise<{ bytes: Uint8Array; stats: CompressStats }> {
  const doc = await loadPlain(bytes);
  const entries = listImages(doc).filter((e) => !e.isMask);
  const stats: CompressStats = { imagesFound: entries.length, recompressed: 0, untouched: 0, bytesBefore: bytes.length, bytesAfter: bytes.length };

  for (const [i, entry] of entries.entries()) {
    onProgress?.(i / Math.max(1, entries.length));
    const dict = entry.stream.dict;
    const original = entry.stream.contents;
    const tooSmall = entry.width * entry.height < MIN_PIXELS;
    const hasColorKeyMask = dict.lookup(N('Mask')) instanceof PDFArray;
    if (tooSmall || hasColorKeyMask) {
      stats.untouched++;
      continue;
    }

    try {
      let source: RgbaImage | null;
      if (isDct(dict)) {
        const cs = resolveColorSpace(doc.context, dict.get(N('ColorSpace')));
        // CMYK JPEGs decode unreliably through the browser; leave them.
        source = cs && cs.kind !== 'cmyk' && !(dict.lookup(N('Decode')) instanceof PDFArray) ? await codec.decodeJpeg(original) : null;
      } else {
        source = decodeImageToRgba(doc.context, entry.stream);
      }
      if (!source) {
        stats.untouched++;
        continue;
      }
      const encoded = await codec.encodeJpeg(source, { quality: opts.quality, maxDimension: opts.maxDimension });
      if (encoded.bytes.length > original.length * (1 - MIN_SAVING)) {
        stats.untouched++;
        continue;
      }

      const next = doc.context.obj({});
      for (const [key, value] of dict.entries()) {
        const k = key.decodeText();
        if (['Filter', 'DecodeParms', 'DP', 'Length', 'ColorSpace', 'Width', 'Height', 'BitsPerComponent', 'Decode', 'Subtype', 'Type'].includes(k)) continue;
        next.set(key, value);
      }
      next.set(N('Type'), N('XObject'));
      next.set(N('Subtype'), N('Image'));
      next.set(N('Width'), PDFNumber.of(encoded.width));
      next.set(N('Height'), PDFNumber.of(encoded.height));
      next.set(N('ColorSpace'), N('DeviceRGB'));
      next.set(N('BitsPerComponent'), PDFNumber.of(8));
      next.set(N('Filter'), N('DCTDecode'));
      doc.context.assign(entry.ref, PDFRawStream.of(next, encoded.bytes));
      stats.recompressed++;
    } catch (err) {
      // One undecodable image must not fail the whole file.
      console.warn('Could not recompress an image; leaving it unchanged.', err);
      stats.untouched++;
    }
  }
  onProgress?.(1);

  if (stats.recompressed === 0) return { bytes, stats };
  const saved = await doc.save({ useObjectStreams: true });
  if (saved.length >= bytes.length) {
    stats.recompressed = 0;
    stats.untouched = stats.imagesFound;
    return { bytes, stats };
  }
  stats.bytesAfter = saved.length;
  return { bytes: saved, stats };
}
