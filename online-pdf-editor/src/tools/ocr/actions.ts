/**
 * "OCR → searchable PDF": build the current document, recognise the chosen
 * pages with Tesseract (own worker; pdf.js renders them), embed the invisible
 * text layer in a pdf-lib worker, then download the result.
 */
import { baseName, downloadFile } from '../../lib/download';
import { isCancelled } from '../../lib/errors';
import { embedOcrInWorker } from '../../lib/jobs';
import { ocrDocument } from '../../lib/ocrClient';
import { useDocumentStore } from '../../store/documentStore';
import { useUiStore } from '../../store/uiStore';
import { buildFinalDocumentBytes, reportError, withJob } from '../organize/actions';

const ui = () => useUiStore.getState();

export interface OcrRunOptions {
  languages: string[];
  /** Zero-based page positions. */
  pages: number[];
  skipPagesWithText: boolean;
}

export async function runOcr(opts: OcrRunOptions): Promise<boolean> {
  const { doc, fileName } = useDocumentStore.getState();
  if (!doc) return false;
  const base = baseName(fileName);
  const outputName = `${base}-ocr.pdf`;
  let cancelled = false;

  try {
    const built = await buildFinalDocumentBytes(outputName);
    ui().setJob({ label: 'Recognizing text (OCR)', progress: 0, cancel: () => (cancelled = true) });
    const result = await ocrDocument(built, {
      ...opts,
      isCancelled: () => cancelled,
      onProgress: (progress, detail) => ui().updateJob({ progress, detail }),
    });

    if (result.pagesRecognized === 0) {
      ui().toast('info', 'Nothing to do: every selected page already contains text.');
      return false;
    }
    if (result.wordCount === 0) {
      ui().toast('error', 'No text could be recognised. Check that the language matches the document and the scan is legible.');
      return false;
    }

    ui().setJob(null);
    const bytes = await withJob('Adding searchable text layer', (onProgress) => embedOcrInWorker(built, result.wordsByPage, onProgress));
    downloadFile({ name: outputName, bytes, mime: 'application/pdf' });
    const skipped = result.pagesSkipped > 0 ? ` (${result.pagesSkipped} page${result.pagesSkipped === 1 ? '' : 's'} already had text)` : '';
    ui().toast('success', `Recognised ${result.wordCount} words on ${result.pagesRecognized} page${result.pagesRecognized === 1 ? '' : 's'}${skipped}.`);
    return true;
  } catch (err) {
    if (isCancelled(err)) ui().toast('info', 'Cancelled.');
    else reportError(err);
    return false;
  } finally {
    ui().setJob(null);
  }
}
