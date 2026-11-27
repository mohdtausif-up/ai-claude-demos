import { useRef, useState } from 'react';
import { describeBatchSpec, type BatchSpec } from '../../lib/batch';
import { DEFAULT_DESIGN_SETTINGS, type DesignSettings } from '../../lib/design';
import { formatBytes } from '../../lib/download';
import type { OutputFile } from '../../lib/jobTypes';
import { downloadBatchResults, startBatch, type BatchItemState, type BatchRun } from '../../tools/batch/actions';
import DesignDialog from '../Toolbar/DesignDialog';
import Modal, { PrimaryButton, SecondaryButton } from '../common/Modal';

const STATUS_LABEL: Record<BatchItemState['status'], string> = {
  queued: 'Waiting',
  running: 'Processing',
  done: 'Done',
  failed: 'Failed',
  cancelled: 'Cancelled',
};

/** Apply one set of operations to many PDFs, each processed in a background worker with its own progress. */
export default function BatchDialog({ onClose }: { onClose: () => void }) {
  const [files, setFiles] = useState<File[]>([]);
  const [design, setDesign] = useState<DesignSettings>(DEFAULT_DESIGN_SETTINGS);
  const [designOpen, setDesignOpen] = useState(false);
  const [rotate, setRotate] = useState<0 | 90 | 180 | 270>(0);
  const [flatten, setFlatten] = useState(false);
  const [compress, setCompress] = useState(false);
  const [quality, setQuality] = useState(0.6);
  const [items, setItems] = useState<BatchItemState[]>([]);
  const [results, setResults] = useState<OutputFile[] | null>(null);
  const [running, setRunning] = useState(false);
  const runRef = useRef<BatchRun | null>(null);
  const inputRef = useRef<HTMLInputElement>(null);

  const spec: BatchSpec = {
    design,
    rotate: rotate || undefined,
    flattenForms: flatten || undefined,
    compress: compress ? { quality, maxDimension: 1600 } : undefined,
  };
  const steps = describeBatchSpec(spec);
  const designSteps = describeBatchSpec({ design });

  const start = async () => {
    setResults(null);
    setRunning(true);
    const run = startBatch(files, spec, setItems);
    runRef.current = run;
    setResults(await run.done);
    setRunning(false);
  };

  const finished = results !== null;
  const failed = items.filter((i) => i.status === 'failed').length;

  return (
    <Modal
      title="Batch process PDFs"
      widthClass="max-w-2xl"
      onClose={() => {
        runRef.current?.cancel();
        onClose();
      }}
      footer={
        <>
          {running ? (
            <SecondaryButton onClick={() => runRef.current?.cancel()}>Cancel batch</SecondaryButton>
          ) : (
            <SecondaryButton onClick={onClose}>Close</SecondaryButton>
          )}
          {finished && results.length > 0 && (
            <PrimaryButton onClick={() => downloadBatchResults(results)}>{results.length === 1 ? 'Download result' : `Download ${results.length} files (ZIP)`}</PrimaryButton>
          )}
          {!finished && !running && (
            <PrimaryButton onClick={() => void start()} disabled={files.length === 0 || steps.length === 0}>
              Process {files.length || ''} file{files.length === 1 ? '' : 's'}
            </PrimaryButton>
          )}
        </>
      }
    >
      <p className="text-xs text-slate-500">Everything runs in your browser — the files are never uploaded. Original files are not modified; results are downloaded.</p>

      {items.length === 0 ? (
        <>
          <div className="mt-3">
            <button type="button" onClick={() => inputRef.current?.click()} className="rounded-md bg-slate-100 px-3 py-1.5 text-sm font-medium hover:bg-slate-200">
              {files.length ? 'Change files…' : 'Choose PDF files…'}
            </button>
            <input
              ref={inputRef}
              type="file"
              multiple
              accept="application/pdf,.pdf"
              data-testid="batch-file-input"
              aria-label="Choose PDF files for batch processing"
              className="hidden"
              onChange={(e) => setFiles([...(e.target.files ?? [])])}
            />
            {files.length > 0 && (
              <ul className="mt-2 max-h-28 overflow-y-auto text-sm text-slate-700" data-testid="batch-file-list">
                {files.map((f, i) => (
                  <li key={i} className="truncate">
                    {f.name} <span className="text-slate-600">({formatBytes(f.size)})</span>
                  </li>
                ))}
              </ul>
            )}
          </div>

          <fieldset className="mt-4 space-y-2 rounded-lg border border-slate-200 p-3 text-sm">
            <legend className="px-1 text-slate-600">Apply to every file</legend>
            <div className="flex flex-wrap items-center gap-2">
              <span className="font-medium text-slate-800">Design</span>
              <button type="button" onClick={() => setDesignOpen(true)} className="rounded bg-slate-100 px-2 py-1 text-xs font-medium hover:bg-slate-200">
                Watermark, page numbers, header/footer, background…
              </button>
              <span className="text-xs text-slate-500">{designSteps.length ? `On: ${designSteps.join(', ')}` : 'Nothing enabled'}</span>
            </div>
            <label className="flex items-center gap-2">
              <span className="font-medium text-slate-800">Rotate all pages</span>
              <select value={rotate} onChange={(e) => setRotate(Number(e.target.value) as 0 | 90 | 180 | 270)} className="rounded border border-slate-200 px-1.5 py-1" aria-label="Rotate all pages">
                <option value={0}>No</option>
                <option value={90}>90° clockwise</option>
                <option value={180}>180°</option>
                <option value={270}>90° counter-clockwise</option>
              </select>
            </label>
            <label className="flex items-center gap-2">
              <input type="checkbox" checked={flatten} onChange={(e) => setFlatten(e.target.checked)} />
              <span className="font-medium text-slate-800">Flatten form fields</span>
            </label>
            <div className="flex flex-wrap items-center gap-2">
              <label className="flex items-center gap-2">
                <input type="checkbox" checked={compress} onChange={(e) => setCompress(e.target.checked)} />
                <span className="font-medium text-slate-800">Compress images</span>
              </label>
              {compress && (
                <label className="flex items-center gap-2 text-xs text-slate-600">
                  quality
                  <input type="range" min={0.2} max={0.95} step={0.05} value={quality} onChange={(e) => setQuality(Number(e.target.value))} aria-label="Compression quality" />
                  {Math.round(quality * 100)}%
                </label>
              )}
            </div>
          </fieldset>
          {files.length > 0 && steps.length === 0 && <p className="mt-2 text-xs text-amber-700">Turn on at least one operation above.</p>}
        </>
      ) : (
        <>
          <ul className="mt-3 divide-y divide-slate-100 text-sm" data-testid="batch-progress">
            {items.map((item) => (
              <li key={item.id} className="py-2">
                <div className="flex items-center justify-between gap-2">
                  <span className="min-w-0 flex-1 truncate">{item.name}</span>
                  <span
                    data-status={item.status}
                    className={`shrink-0 text-xs font-medium ${item.status === 'done' ? 'text-green-700' : item.status === 'failed' ? 'text-red-600' : 'text-slate-500'}`}
                  >
                    {STATUS_LABEL[item.status]}
                    {item.status === 'done' && item.sizeAfter !== undefined ? ` · ${formatBytes(item.sizeBefore)} → ${formatBytes(item.sizeAfter)}` : ''}
                  </span>
                </div>
                {item.status === 'running' && (
                  <div className="mt-1 h-1.5 overflow-hidden rounded bg-slate-100" role="progressbar" aria-valuenow={Math.round(item.progress * 100)} aria-valuemin={0} aria-valuemax={100}>
                    <div className="h-full bg-blue-500 transition-all" style={{ width: `${Math.round(item.progress * 100)}%` }} />
                  </div>
                )}
                {item.error && <p className="mt-1 text-xs text-red-600">{item.error}</p>}
              </li>
            ))}
          </ul>
          {finished && (
            <p className="mt-2 text-sm text-slate-700" data-testid="batch-summary">
              {results.length} of {items.length} file{items.length === 1 ? '' : 's'} processed{failed ? `, ${failed} failed` : ''}.
            </p>
          )}
        </>
      )}

      {designOpen && (
        <DesignDialog
          title="Batch design"
          subtitle="Applied to every page of every file."
          confirmLabel="Use these settings"
          settings={design}
          onCancel={() => setDesignOpen(false)}
          onConfirm={(s) => {
            setDesign(s);
            setDesignOpen(false);
          }}
        />
      )}
    </Modal>
  );
}
