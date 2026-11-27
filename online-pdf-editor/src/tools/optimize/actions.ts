/** Compress, extract-images, grayscale and repair — the "Optimize & maintain" tools. */
import { baseName, downloadFile, formatBytes } from '../../lib/download';
import { isCancelled } from '../../lib/errors';
import { compressInWorker, extractImagesInWorker, repairInWorker } from '../../lib/jobs';
import { rasterizeToGrayscale } from '../../lib/pdfConvert';
import type { CompressOptions } from '../../lib/pdfImage';
import { useDocumentStore } from '../../store/documentStore';
import { useUiStore } from '../../store/uiStore';
import { zipFiles } from '../convert/actions';
import { buildFinalDocumentBytes, reportError, withJob } from '../organize/actions';

const ui = () => useUiStore.getState();

export async function compressDocument(options: CompressOptions): Promise<boolean> {
  const { doc, fileName } = useDocumentStore.getState();
  if (!doc) return false;
  const outputName = `${baseName(fileName)}-compressed.pdf`;
  try {
    const built = await buildFinalDocumentBytes(outputName);
    const { bytes, stats } = await withJob('Compressing images', (onProgress) => compressInWorker(built, options, onProgress));
    if (!stats || stats.imagesFound === 0) {
      ui().toast('info', 'This PDF has no embedded images, and compression only re-encodes images — there is nothing to reduce.');
      return false;
    }
    if (stats.recompressed === 0) {
      ui().toast('info', `None of the ${stats.imagesFound} image${stats.imagesFound === 1 ? '' : 's'} could be made smaller at this quality. Try a lower quality or a smaller maximum size.`);
      return false;
    }
    downloadFile({ name: outputName, bytes, mime: 'application/pdf' });
    const percent = Math.round((1 - stats.bytesAfter / stats.bytesBefore) * 100);
    ui().toast(
      'success',
      `Compressed ${formatBytes(stats.bytesBefore)} → ${formatBytes(stats.bytesAfter)} (${percent}% smaller). ${stats.recompressed} of ${stats.imagesFound} images re-encoded.`,
    );
    return true;
  } catch (err) {
    reportError(err);
    return false;
  } finally {
    ui().setJob(null);
  }
}

export async function extractAllImages(): Promise<boolean> {
  const { doc, fileName } = useDocumentStore.getState();
  if (!doc) return false;
  const base = baseName(fileName);
  try {
    const built = await buildFinalDocumentBytes(`${base}.pdf`);
    const { images, skipped } = await withJob('Extracting images', (onProgress) => extractImagesInWorker(built, onProgress));
    if (images.length === 0) {
      ui().toast('info', skipped > 0 ? `Found ${skipped} image${skipped === 1 ? '' : 's'}, but none use an encoding that can be exported.` : 'This PDF contains no images.');
      return false;
    }
    if (images.length === 1) downloadFile({ name: `${base}-${images[0].name}`, bytes: images[0].bytes, mime: images[0].mime });
    else downloadFile({ name: `${base}-images.zip`, bytes: zipFiles(images), mime: 'application/zip' });
    const note = skipped > 0 ? ` ${skipped} more use an encoding that can't be exported (e.g. CMYK or scanned-fax data).` : '';
    ui().toast(skipped > 0 ? 'info' : 'success', `Extracted ${images.length} image${images.length === 1 ? '' : 's'}.${note}`);
    return true;
  } catch (err) {
    reportError(err);
    return false;
  } finally {
    ui().setJob(null);
  }
}

export async function convertToGrayscale(): Promise<boolean> {
  const { doc, fileName } = useDocumentStore.getState();
  if (!doc) return false;
  const ok = await ui().askConfirm({
    title: 'Convert to grayscale?',
    message:
      'Every page is rendered to an image and rebuilt as grayscale. Text will no longer be selectable or searchable, and vector sharpness is lost. Your open document is not changed — this saves a new copy.',
    confirmLabel: 'Convert',
    destructive: true,
  });
  if (!ok) return false;
  const outputName = `${baseName(fileName)}-grayscale.pdf`;
  let cancelled = false;
  try {
    const built = await buildFinalDocumentBytes(outputName);
    ui().setJob({ label: 'Converting to grayscale', progress: 0, cancel: () => (cancelled = true) });
    const bytes = await rasterizeToGrayscale(built, {
      onProgress: (progress) => ui().updateJob({ progress }),
      isCancelled: () => cancelled,
    });
    downloadFile({ name: outputName, bytes, mime: 'application/pdf' });
    ui().toast('success', 'Grayscale copy saved.');
    return true;
  } catch (err) {
    if (isCancelled(err)) ui().toast('info', 'Cancelled.');
    else reportError(err);
    return false;
  } finally {
    ui().setJob(null);
  }
}

/**
 * Repairs damaged PDFs (lib/repair.ts: re-save, reconstructed trailer, rebuilt
 * page tree). Best effort (PRD §5.9) — a file that still can't be recovered is
 * reported as such. Returns the repaired files, ready for the normal open path
 * (which validates them again).
 */
export async function repairFiles(files: File[]): Promise<File[]> {
  const repaired: File[] = [];
  for (const file of files) {
    try {
      const original = new Uint8Array(await file.arrayBuffer());
      const fixed = await withJob(`Repairing ${file.name}`, (p) => repairInWorker(original, p));
      repaired.push(new File([fixed as Uint8Array<ArrayBuffer>], file.name, { type: 'application/pdf' }));
    } catch (err) {
      reportError(err);
    }
  }
  return repaired;
}
