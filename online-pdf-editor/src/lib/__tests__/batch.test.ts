import { PDFDocument } from 'pdf-lib';
import { describe, expect, it } from 'vitest';
import { describeBatchSpec, processBatchItem } from '../batch';
import { DEFAULT_DESIGN_SETTINGS } from '../design';
import { deletePreset, listPresets, normalizeSettings, savePreset } from '../presets';
import { encodePng, type ImageCodec } from '../pdfImage';
import { outputNames } from '../../tools/batch/actions';
import { makePdf } from './fixtures';

const codec: ImageCodec = {
  decodeJpeg: async () => ({ width: 1, height: 1, data: new Uint8Array(4) }),
  encodeJpeg: async (img) => ({ bytes: new Uint8Array(200).fill(9), width: img.width, height: img.height }),
};

const withDesign = (patch: Partial<typeof DEFAULT_DESIGN_SETTINGS>) => ({ ...DEFAULT_DESIGN_SETTINGS, ...patch });

describe('processBatchItem', () => {
  it('applies a watermark and page numbers to every page', async () => {
    const original = await makePdf([[300, 300], [300, 300]]);
    const design = withDesign({
      watermark: { ...DEFAULT_DESIGN_SETTINGS.watermark, enabled: true, text: 'BATCHMARK' },
      pageNumbers: { ...DEFAULT_DESIGN_SETTINGS.pageNumbers, enabled: true },
    });
    const { bytes } = await processBatchItem(original, 'a.pdf', { design }, codec);
    const out = await PDFDocument.load(bytes);
    expect(out.getPageCount()).toBe(2);
    expect(bytes.length).toBeGreaterThan(original.length); // the extra text/fonts were added
  });

  it('rotates every page by the requested amount, on top of existing rotation', async () => {
    const original = await makePdf([[300, 400], [300, 400]], { rotations: [0, 90] });
    const { bytes } = await processBatchItem(original, 'a.pdf', { rotate: 90 }, codec);
    const out = await PDFDocument.load(bytes);
    expect(out.getPages().map((p) => p.getRotation().angle)).toEqual([90, 180]);
  });

  it('compresses images after the build step, and reports stats', async () => {
    const doc = await PDFDocument.create();
    const page = doc.addPage([300, 300]);
    const data = new Uint8Array(100 * 100 * 4);
    let seed = 2463534242;
    for (let i = 0; i < data.length; i++) {
      seed ^= seed << 13;
      seed ^= seed >>> 17;
      seed ^= seed << 5;
      data[i] = i % 4 === 3 ? 255 : (seed >>> 0) & 255;
    }
    page.drawImage(await doc.embedPng(encodePng({ width: 100, height: 100, data }, false)), { x: 0, y: 0, width: 100, height: 100 });
    const original = await doc.save();
    const { bytes, stats } = await processBatchItem(original, 'img.pdf', { compress: { quality: 0.5, maxDimension: null } }, codec);
    expect(stats?.recompressed).toBe(1);
    expect(bytes.length).toBeLessThan(original.length);
  });

  it('refuses an empty spec', async () => {
    await expect(processBatchItem(await makePdf([[100, 100]]), 'a.pdf', {}, codec)).rejects.toThrow(/at least one operation/);
  });

  it('fails clearly on a file that is not a PDF', async () => {
    await expect(processBatchItem(new Uint8Array([1, 2, 3, 4, 5, 6]), 'x.pdf', { rotate: 90 }, codec)).rejects.toThrow(/not a PDF/);
  });

  it('describes which steps a spec runs', () => {
    expect(describeBatchSpec({ rotate: 180, flattenForms: true, compress: { quality: 0.5, maxDimension: null } })).toEqual(['rotate 180°', 'flatten forms', 'compress images']);
    expect(describeBatchSpec({ design: DEFAULT_DESIGN_SETTINGS })).toEqual([]);
  });
});

describe('outputNames', () => {
  it('suffixes and de-duplicates', () => {
    expect(outputNames(['a.pdf', 'b.PDF', 'a.pdf'])).toEqual(['a-processed.pdf', 'b-processed.pdf', 'a-processed-2.pdf']);
  });
});

describe('design presets', () => {
  const memory = () => {
    const data = new Map<string, string>();
    return { getItem: (k: string) => data.get(k) ?? null, setItem: (k: string, v: string) => void data.set(k, v) };
  };

  it('saves, lists, overwrites and deletes by name', () => {
    const storage = memory();
    expect(listPresets(storage)).toEqual([]);
    expect(savePreset('Draft', DEFAULT_DESIGN_SETTINGS, storage)).toBe(true);
    const custom = withDesign({ watermark: { ...DEFAULT_DESIGN_SETTINGS.watermark, enabled: true, text: 'DRAFT' } });
    savePreset('Draft', custom, storage); // same name overwrites
    savePreset('Other', DEFAULT_DESIGN_SETTINGS, storage);
    expect(listPresets(storage).map((p) => p.name).sort()).toEqual(['Draft', 'Other']);
    expect(listPresets(storage).find((p) => p.name === 'Draft')!.settings.watermark.text).toBe('DRAFT');
    deletePreset('Draft', storage);
    expect(listPresets(storage).map((p) => p.name)).toEqual(['Other']);
  });

  it('rejects empty names and survives missing or corrupt storage', () => {
    expect(savePreset('  ', DEFAULT_DESIGN_SETTINGS, memory())).toBe(false);
    expect(savePreset('x', DEFAULT_DESIGN_SETTINGS, null)).toBe(false);
    expect(listPresets(null)).toEqual([]);
    const bad = memory();
    bad.setItem('clientpdf.designPresets.v1', '{not json');
    expect(listPresets(bad)).toEqual([]);
  });

  it('fills missing fields of an older preset with defaults', () => {
    const normalized = normalizeSettings({ watermark: { text: 'Only text' } as never });
    expect(normalized.watermark.text).toBe('Only text');
    expect(normalized.watermark.opacity).toBe(DEFAULT_DESIGN_SETTINGS.watermark.opacity);
    expect(normalized.pageNumbers).toEqual(DEFAULT_DESIGN_SETTINGS.pageNumbers);
  });
});
