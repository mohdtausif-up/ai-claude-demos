/**
 * Batch pipeline: one spec applied to many files. A spec is a fixed sequence of
 * steps — design overlays / rotation / form flattening (through the normal
 * page-model build), then image compression — so any combination can be run
 * over a stack of PDFs. Pure (codec injected), so it runs in a Web Worker and
 * under Node tests.
 */
import type { DesignSettings } from './design';
import { PdfError } from './errors';
import { type Rotation, pageRefsForSource } from './pageModel';
import { buildPdf, inspectPdf } from './pdfBuild';
import { compressPdfImages, type CompressOptions, type CompressStats, type ImageCodec } from './pdfImage';

export interface BatchSpec {
  /** Watermark / page numbers / header-footer / background, applied to every page. */
  design?: DesignSettings;
  /** Extra clockwise rotation for every page. */
  rotate?: 90 | 180 | 270;
  flattenForms?: boolean;
  compress?: CompressOptions;
}

export function describeBatchSpec(spec: BatchSpec): string[] {
  const steps: string[] = [];
  const d = spec.design;
  if (d?.watermark.enabled) steps.push('watermark');
  if (d?.pageNumbers.enabled) steps.push('page numbers');
  if (d?.headerFooter.enabled) steps.push('header & footer');
  if (d?.background.enabled) steps.push('background');
  if (spec.rotate) steps.push(`rotate ${spec.rotate}°`);
  if (spec.flattenForms) steps.push('flatten forms');
  if (spec.compress) steps.push('compress images');
  return steps;
}

export interface BatchItemResult {
  bytes: Uint8Array;
  stats?: CompressStats;
}

export async function processBatchItem(
  bytes: Uint8Array,
  name: string,
  spec: BatchSpec,
  codec: ImageCodec,
  onProgress?: (fraction: number) => void,
): Promise<BatchItemResult> {
  if (describeBatchSpec(spec).length === 0) throw new PdfError('empty', 'Choose at least one operation to apply.');

  let current = bytes;
  const needsBuild = describeBatchSpec({ ...spec, compress: undefined }).length > 0;
  if (needsBuild) {
    const info = await inspectPdf(bytes, name);
    const source = { id: 'batch-src', name, bytes, pages: info.pages };
    const refs = pageRefsForSource(source).map((ref) => ({
      ...ref,
      rotation: ((ref.rotation + (spec.rotate ?? 0)) % 360) as Rotation,
    }));
    current = await buildPdf({ [source.id]: bytes }, refs, {
      design: spec.design,
      outputName: name,
      flattenForms: spec.flattenForms,
      sourceNames: { [source.id]: name },
      onProgress: (f) => onProgress?.(spec.compress ? f * 0.5 : f),
    });
  }

  if (!spec.compress) return { bytes: current };
  const result = await compressPdfImages(current, spec.compress, codec, (f) => onProgress?.(needsBuild ? 0.5 + f * 0.5 : f));
  return { bytes: result.bytes, stats: result.stats };
}
