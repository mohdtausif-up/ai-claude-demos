/**
 * Batch runner: applies one BatchSpec to many files, each in its own Web
 * Worker (a couple at a time), reporting per-file progress. Files that fail
 * (damaged, password-protected, not a PDF) are listed with the reason and
 * don't stop the rest.
 */
import { baseName, downloadFile } from '../../lib/download';
import { isCancelled, toUserMessage } from '../../lib/errors';
import type { BatchSpec } from '../../lib/batch';
import { batchItemInWorker, type JobHandle } from '../../lib/jobs';
import type { OutputFile } from '../../lib/jobTypes';
import { zipFiles } from '../convert/actions';

export type BatchStatus = 'queued' | 'running' | 'done' | 'failed' | 'cancelled';

export interface BatchItemState {
  id: number;
  name: string;
  status: BatchStatus;
  /** 0..1 while running. */
  progress: number;
  error?: string;
  sizeBefore: number;
  sizeAfter?: number;
}

export interface BatchRun {
  cancel(): void;
  /** Resolves when every file has finished, failed or been cancelled. */
  done: Promise<OutputFile[]>;
}

const CONCURRENCY = 2;

function isPdfLike(file: File): boolean {
  return file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
}

/** Output names: `<name>-processed.pdf`, de-duplicated when two inputs share a name. */
export function outputNames(inputs: string[]): string[] {
  const used = new Map<string, number>();
  return inputs.map((name) => {
    const base = `${baseName(name)}-processed`;
    const n = (used.get(base) ?? 0) + 1;
    used.set(base, n);
    return n === 1 ? `${base}.pdf` : `${base}-${n}.pdf`;
  });
}

export function startBatch(files: File[], spec: BatchSpec, onChange: (items: BatchItemState[]) => void): BatchRun {
  const items: BatchItemState[] = files.map((f, id) => ({ id, name: f.name, status: 'queued', progress: 0, sizeBefore: f.size }));
  const names = outputNames(files.map((f) => f.name));
  const outputs = new Map<number, OutputFile>();
  const running = new Set<JobHandle<unknown>>();
  let cancelled = false;
  let next = 0;

  const emit = () => onChange(items.map((i) => ({ ...i })));
  const update = (id: number, patch: Partial<BatchItemState>) => {
    Object.assign(items[id], patch);
    emit();
  };

  async function runOne(id: number): Promise<void> {
    const file = files[id];
    if (!isPdfLike(file)) {
      update(id, { status: 'failed', error: 'Not a PDF file.' });
      return;
    }
    update(id, { status: 'running', progress: 0 });
    try {
      const bytes = new Uint8Array(await file.arrayBuffer());
      const handle = batchItemInWorker(bytes, file.name, spec, (progress) => update(id, { progress }));
      running.add(handle);
      try {
        const result = await handle.promise;
        outputs.set(id, { name: names[id], bytes: result.bytes, mime: 'application/pdf' });
        update(id, { status: 'done', progress: 1, sizeAfter: result.bytes.length });
      } finally {
        running.delete(handle);
      }
    } catch (err) {
      if (isCancelled(err)) update(id, { status: 'cancelled' });
      else update(id, { status: 'failed', error: toUserMessage(err) });
    }
  }

  async function worker(): Promise<void> {
    while (!cancelled && next < files.length) await runOne(next++);
  }

  emit();
  const done = Promise.all(Array.from({ length: Math.min(CONCURRENCY, files.length) }, worker)).then(() => {
    for (const item of items) if (item.status === 'queued') item.status = 'cancelled';
    emit();
    return [...outputs.entries()].sort(([a], [b]) => a - b).map(([, file]) => file);
  });

  return {
    cancel: () => {
      cancelled = true;
      for (const handle of running) handle.cancel();
    },
    done,
  };
}

/** Saves batch results: the file itself for one result, otherwise a ZIP. */
export function downloadBatchResults(files: OutputFile[]): void {
  if (files.length === 0) return;
  if (files.length === 1) downloadFile(files[0]);
  else downloadFile({ name: 'clientpdf-batch.zip', bytes: zipFiles(files), mime: 'application/zip' });
}
