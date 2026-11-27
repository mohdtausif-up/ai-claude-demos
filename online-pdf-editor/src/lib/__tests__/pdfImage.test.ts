import { PDFDocument, PDFName, PDFNumber, PDFRawStream } from 'pdf-lib';
import { describe, expect, it } from 'vitest';
import { compressPdfImages, decodeImageToRgba, encodePng, extractImages, listImages, type ImageCodec, type RgbaImage } from '../pdfImage';

/** Deterministic noisy RGBA image: compresses badly with Flate, so there's something to shrink. */
function noisyImage(width: number, height: number, alpha = false): RgbaImage {
  const data = new Uint8Array(width * height * 4);
  let seed = 2463534242; // xorshift32: full-entropy bytes, unlike a multiplicative LCG in JS doubles
  const next = () => {
    seed ^= seed << 13;
    seed ^= seed >>> 17;
    seed ^= seed << 5;
    return seed >>> 0;
  };
  for (let i = 0; i < data.length; i += 4) {
    const r = next();
    data[i] = r & 255;
    data[i + 1] = (r >> 8) & 255;
    data[i + 2] = (r >> 16) & 255;
    data[i + 3] = alpha ? (i / 4) % 256 : 255;
  }
  return { width, height, data };
}

async function pdfWithImages(images: { png: Uint8Array }[]): Promise<Uint8Array> {
  const doc = await PDFDocument.create();
  for (const { png } of images) {
    const page = doc.addPage([300, 300]);
    const img = await doc.embedPng(png);
    page.drawImage(img, { x: 10, y: 10, width: 200, height: 200 });
  }
  return doc.save();
}

const fakeCodec = (jpegSize: number): ImageCodec => ({
  decodeJpeg: async () => noisyImage(80, 80),
  encodeJpeg: async (img) => ({ bytes: new Uint8Array(jpegSize).fill(7), width: img.width, height: img.height }),
});

describe('encodePng', () => {
  it('produces a PNG that pdf-lib itself accepts, with the right dimensions', async () => {
    const png = encodePng(noisyImage(7, 5), false);
    expect([...png.slice(1, 4)]).toEqual([0x50, 0x4e, 0x47]);
    const doc = await PDFDocument.create();
    const img = await doc.embedPng(png);
    expect(img.width).toBe(7);
    expect(img.height).toBe(5);
  });

  it('keeps an alpha channel when asked', async () => {
    const png = encodePng(noisyImage(6, 6, true), true);
    const doc = await PDFDocument.load(await pdfWithImages([{ png }]));
    // pdf-lib emits the alpha plane as a separate /SMask image object.
    const smasks = [...doc.context.enumerateIndirectObjects()].filter(
      ([, o]) => o instanceof PDFRawStream && o.dict.get(PDFName.of('ColorSpace'))?.toString() === '/DeviceGray',
    );
    expect(smasks.length).toBe(1);
  });
});

describe('listImages / decodeImageToRgba', () => {
  it('finds images, tags their page, and flags soft masks as masks', async () => {
    const bytes = await pdfWithImages([{ png: encodePng(noisyImage(16, 16), false) }, { png: encodePng(noisyImage(16, 16, true), true) }]);
    const doc = await PDFDocument.load(bytes);
    const entries = listImages(doc);
    const pictures = entries.filter((e) => !e.isMask);
    expect(pictures.map((e) => e.pageIndex).sort()).toEqual([0, 1]);
    expect(entries.some((e) => e.isMask)).toBe(true);
  });

  it('round-trips pixel data through a Flate image stream', async () => {
    const src = noisyImage(9, 4);
    const doc = await PDFDocument.load(await pdfWithImages([{ png: encodePng(src, false) }]));
    const [entry] = listImages(doc);
    const decoded = decodeImageToRgba(doc.context, entry.stream)!;
    expect(decoded.width).toBe(9);
    expect([...decoded.data]).toEqual([...src.data]);
  });

  it('declines encodings it does not understand', async () => {
    const doc = await PDFDocument.create();
    const dict = doc.context.obj({ Type: 'XObject', Subtype: 'Image', Width: 4, Height: 4, ColorSpace: 'DeviceCMYK', BitsPerComponent: 8 });
    const stream = PDFRawStream.of(dict, new Uint8Array(64));
    expect(decodeImageToRgba(doc.context, stream)).toBeNull();
  });
});

describe('extractImages', () => {
  it('exports Flate images as PNG, named by page, and decodes them back identically', async () => {
    const src = noisyImage(12, 10);
    const result = await extractImages(await pdfWithImages([{ png: encodePng(src, false) }]));
    expect(result.skipped).toBe(0);
    expect(result.images.map((i) => i.name)).toEqual(['page-1-image-1.png']);
    const doc = await PDFDocument.create();
    const back = await doc.embedPng(result.images[0].bytes);
    expect([back.width, back.height]).toEqual([12, 10]);
  });

  it('exports an image with transparency as an RGBA PNG and ignores the mask as a separate picture', async () => {
    const result = await extractImages(await pdfWithImages([{ png: encodePng(noisyImage(10, 10, true), true) }]));
    expect(result.images).toHaveLength(1);
    expect(result.images[0].bytes[25]).toBe(6); // IHDR colour type byte: 6 = RGBA
  });

  it('passes JPEG (DCT) streams through byte-for-byte', async () => {
    const doc = await PDFDocument.create();
    const page = doc.addPage([100, 100]);
    const jpegBytes = new Uint8Array([0xff, 0xd8, 0xff, 0xe0, 1, 2, 3, 0xff, 0xd9]);
    const dict = doc.context.obj({ Type: 'XObject', Subtype: 'Image', Width: 8, Height: 8, ColorSpace: 'DeviceRGB', BitsPerComponent: 8, Filter: 'DCTDecode' });
    const ref = doc.context.register(PDFRawStream.of(dict, jpegBytes));
    page.node.setXObject(PDFName.of('Im1'), ref);
    const result = await extractImages(await doc.save());
    expect(result.images).toHaveLength(1);
    expect(result.images[0].name).toBe('page-1-image-1.jpg');
    expect([...result.images[0].bytes]).toEqual([...jpegBytes]);
  });

  it('counts unsupported images instead of failing', async () => {
    const doc = await PDFDocument.create();
    const page = doc.addPage([100, 100]);
    const dict = doc.context.obj({ Type: 'XObject', Subtype: 'Image', Width: 8, Height: 8, ColorSpace: 'DeviceCMYK', BitsPerComponent: 8 });
    page.node.setXObject(PDFName.of('Im1'), doc.context.register(PDFRawStream.of(dict, new Uint8Array(256))));
    const result = await extractImages(await doc.save());
    expect(result.images).toHaveLength(0);
    expect(result.skipped).toBe(1);
  });

  it('returns nothing for a PDF without images', async () => {
    const doc = await PDFDocument.create();
    doc.addPage();
    expect(await extractImages(await doc.save())).toEqual({ images: [], skipped: 0 });
  });
});

describe('compressPdfImages', () => {
  it('replaces a large Flate image with a smaller JPEG stream and shrinks the file', async () => {
    const original = await pdfWithImages([{ png: encodePng(noisyImage(128, 128), false) }]);
    const { bytes, stats } = await compressPdfImages(original, { quality: 0.5, maxDimension: null }, fakeCodec(500));
    expect(stats.recompressed).toBe(1);
    expect(bytes.length).toBeLessThan(original.length);
    expect(stats.bytesAfter).toBe(bytes.length);

    const doc = await PDFDocument.load(bytes);
    const [entry] = listImages(doc);
    expect(entry.stream.dict.get(PDFName.of('Filter'))?.toString()).toBe('/DCTDecode');
    expect(entry.stream.dict.get(PDFName.of('ColorSpace'))?.toString()).toBe('/DeviceRGB');
    expect((entry.stream.dict.get(PDFName.of('Width')) as PDFNumber).asNumber()).toBe(128);
    expect(entry.stream.contents.length).toBe(500);
  });

  it('keeps an image that already has an alpha mask linked to its SMask', async () => {
    const original = await pdfWithImages([{ png: encodePng(noisyImage(128, 128, true), true) }]);
    const { bytes, stats } = await compressPdfImages(original, { quality: 0.5, maxDimension: null }, fakeCodec(500));
    expect(stats.recompressed).toBe(1);
    const doc = await PDFDocument.load(bytes);
    const picture = listImages(doc).find((e) => !e.isMask)!;
    expect(picture.stream.dict.get(PDFName.of('SMask'))).toBeDefined();
  });

  it('leaves the file untouched when re-encoding would not make an image smaller', async () => {
    const original = await pdfWithImages([{ png: encodePng(noisyImage(128, 128), false) }]);
    const { bytes, stats } = await compressPdfImages(original, { quality: 0.9, maxDimension: null }, fakeCodec(10_000_000));
    expect(bytes).toBe(original);
    expect(stats.recompressed).toBe(0);
    expect(stats.untouched).toBe(1);
  });

  it('skips tiny images and images in unsupported colour spaces', async () => {
    const doc = await PDFDocument.create();
    const page = doc.addPage([100, 100]);
    const dict = doc.context.obj({ Type: 'XObject', Subtype: 'Image', Width: 128, Height: 128, ColorSpace: 'DeviceCMYK', BitsPerComponent: 8 });
    page.node.setXObject(PDFName.of('Im1'), doc.context.register(PDFRawStream.of(dict, new Uint8Array(128 * 128 * 4))));
    const tiny = await doc.embedPng(encodePng(noisyImage(8, 8), false));
    page.drawImage(tiny, { x: 0, y: 0, width: 8, height: 8 });
    const original = await doc.save();
    const { bytes, stats } = await compressPdfImages(original, { quality: 0.5, maxDimension: null }, fakeCodec(10));
    expect(stats.recompressed).toBe(0);
    expect(stats.untouched).toBe(2);
    expect(bytes).toBe(original);
  });

  it('re-encodes JPEG (DCT) images through the codec', async () => {
    const doc = await PDFDocument.create();
    const page = doc.addPage([100, 100]);
    const dict = doc.context.obj({ Type: 'XObject', Subtype: 'Image', Width: 128, Height: 128, ColorSpace: 'DeviceRGB', BitsPerComponent: 8, Filter: 'DCTDecode' });
    page.node.setXObject(PDFName.of('Im1'), doc.context.register(PDFRawStream.of(dict, new Uint8Array(20_000).fill(1))));
    const { stats } = await compressPdfImages(await doc.save(), { quality: 0.4, maxDimension: 1000 }, fakeCodec(300));
    expect(stats.recompressed).toBe(1);
  });
});
