import { useEffect, useRef, useState } from 'react';
import { diffDocuments, pixelDiff, type PageTextDiff } from '../../lib/compare';
import { toUserMessage } from '../../lib/errors';
import { extractPageLines } from '../../lib/pdfText';
import { openPdfBytes, type pdfjs } from '../../lib/pdfjsSetup';
import { baseName } from '../../lib/download';
import { useDocumentStore } from '../../store/documentStore';
import { useUiStore } from '../../store/uiStore';
import { buildFinalDocumentBytes, loadSources } from '../../tools/organize/actions';
import Modal, { SecondaryButton } from '../common/Modal';

type Tab = 'text' | 'visual';

interface Loaded {
  a: { task: pdfjs.PDFDocumentLoadingTask; doc: pdfjs.PDFDocumentProxy; name: string };
  b: { task: pdfjs.PDFDocumentLoadingTask; doc: pdfjs.PDFDocumentProxy; name: string };
  text: PageTextDiff[];
}

const PREVIEW_WIDTH = 420;

async function pageTexts(doc: pdfjs.PDFDocumentProxy): Promise<string[]> {
  const numbers = Array.from({ length: doc.numPages }, (_, i) => i + 1);
  const pages = await extractPageLines(doc, numbers);
  return pages.map((lines) => lines.map((l) => l.text).join('\n'));
}

/** Renders page `n` (1-based) of `doc` onto `canvas` at `width` px wide — or blank white if the page doesn't exist. */
async function renderInto(canvas: HTMLCanvasElement, doc: pdfjs.PDFDocumentProxy, n: number, width: number, height: number): Promise<void> {
  canvas.width = width;
  canvas.height = height;
  const ctx = canvas.getContext('2d', { willReadFrequently: true })!;
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, width, height);
  if (n > doc.numPages) return;
  const page = await doc.getPage(n);
  const unit = page.getViewport({ scale: 1 });
  await page.render({ canvas, viewport: page.getViewport({ scale: width / unit.width }), background: '#ffffff' }).promise;
  page.cleanup();
}

/** Compares the open document (as it would be downloaded) against a second PDF: word-level text diff plus a pixel diff. */
export default function CompareDialog({ onClose }: { onClose: () => void }) {
  const fileName = useDocumentStore((s) => s.fileName);
  const [loaded, setLoaded] = useState<Loaded | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [tab, setTab] = useState<Tab>('text');
  const [page, setPage] = useState(1);
  const loadedRef = useRef<Loaded | null>(null);

  useEffect(
    () => () => {
      void loadedRef.current?.a.task.destroy();
      void loadedRef.current?.b.task.destroy();
    },
    [],
  );

  const choose = async (file: File | undefined) => {
    if (!file) return;
    setBusy(true);
    setError('');
    try {
      const [source] = await loadSources([file]); // validates, and prompts for a password if needed
      if (!source) {
        setBusy(false);
        return;
      }
      const aBytes = await buildFinalDocumentBytes(`${baseName(fileName)}.pdf`);
      useUiStore.getState().setJob(null);
      const aTask = openPdfBytes(aBytes);
      const bTask = openPdfBytes(source.bytes);
      const [aDoc, bDoc] = await Promise.all([aTask.promise, bTask.promise]);
      const [aText, bText] = await Promise.all([pageTexts(aDoc), pageTexts(bDoc)]);
      const next: Loaded = {
        a: { task: aTask, doc: aDoc, name: fileName },
        b: { task: bTask, doc: bDoc, name: source.name },
        text: diffDocuments(aText, bText),
      };
      void loadedRef.current?.a.task.destroy();
      void loadedRef.current?.b.task.destroy();
      loadedRef.current = next;
      setLoaded(next);
      setPage(Math.max(1, next.text.findIndex((p) => p.changed) + 1));
    } catch (err) {
      setError(toUserMessage(err));
    } finally {
      useUiStore.getState().setJob(null);
      setBusy(false);
    }
  };

  const pageCount = loaded?.text.length ?? 0;
  const changedPages = loaded?.text.filter((p) => p.changed).length ?? 0;

  return (
    <Modal title="Compare PDFs" onClose={onClose} widthClass="max-w-6xl" footer={<SecondaryButton onClick={onClose}>Close</SecondaryButton>}>
      <div className="flex flex-wrap items-center gap-3 text-sm">
        <span className="text-slate-600">
          Original: <strong>{fileName}</strong> (the open document, with your edits)
        </span>
        <label className="cursor-pointer rounded-md bg-blue-600 px-3 py-1.5 font-medium text-white hover:bg-blue-700">
          {loaded ? 'Choose a different PDF…' : 'Choose PDF to compare with…'}
          <input
            type="file"
            accept="application/pdf,.pdf"
            data-testid="compare-file-input"
            className="hidden"
            onChange={(e) => {
              void choose(e.target.files?.[0]);
              e.target.value = '';
            }}
          />
        </label>
        {busy && <span className="text-slate-500">Comparing…</span>}
      </div>
      {error && (
        <p role="alert" className="mt-2 text-sm text-red-600">
          {error}
        </p>
      )}

      {loaded && (
        <>
          <p className="mt-3 text-sm text-slate-700" data-testid="compare-summary">
            Compared with <strong>{loaded.b.name}</strong>.{' '}
            {loaded.a.doc.numPages !== loaded.b.doc.numPages && (
              <span className="text-amber-700">
                Page counts differ ({loaded.a.doc.numPages} vs {loaded.b.doc.numPages}).{' '}
              </span>
            )}
            {changedPages === 0 ? 'No text differences found.' : `${changedPages} of ${pageCount} page${pageCount === 1 ? '' : 's'} have text differences.`}
          </p>

          <div className="mt-3 flex items-center gap-2 border-b border-slate-200 pb-2 text-sm">
            {(['text', 'visual'] as const).map((t) => (
              <button
                key={t}
                type="button"
                onClick={() => setTab(t)}
                className={`rounded px-3 py-1.5 ${tab === t ? 'bg-blue-100 font-medium text-blue-700' : 'text-slate-700 hover:bg-slate-100'}`}
              >
                {t === 'text' ? 'Text differences' : 'Visual differences'}
              </button>
            ))}
            <div className="flex-1" />
            <button type="button" disabled={page <= 1} onClick={() => setPage(page - 1)} className="rounded px-2 py-1 hover:bg-slate-100 disabled:opacity-40" aria-label="Previous page">
              ◀
            </button>
            <span>
              Page {page} of {pageCount}
              {loaded.text[page - 1]?.changed ? ' ●' : ''}
            </span>
            <button type="button" disabled={page >= pageCount} onClick={() => setPage(page + 1)} className="rounded px-2 py-1 hover:bg-slate-100 disabled:opacity-40" aria-label="Next page">
              ▶
            </button>
          </div>

          {tab === 'text' ? <TextDiffView diff={loaded.text[page - 1]} /> : <VisualDiffView loaded={loaded} page={page} />}
        </>
      )}
    </Modal>
  );
}

function TextDiffView({ diff }: { diff: PageTextDiff | undefined }) {
  if (!diff) return null;
  if (!diff.changed) return <p className="mt-3 text-sm text-slate-500">No text differences on this page.</p>;
  return (
    <div className="mt-3">
      <p className="text-xs text-slate-500">
        <span className="rounded bg-red-100 px-1 text-red-800 line-through">removed</span> from the original ({diff.removed} words) ·{' '}
        <span className="rounded bg-green-100 px-1 text-green-800">added</span> in the other file ({diff.added} words)
      </p>
      <div data-testid="text-diff" className="mt-2 max-h-[50vh] overflow-y-auto whitespace-pre-wrap rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm leading-relaxed">
        {diff.parts.map((part, i) =>
          part.kind === 'same' ? (
            <span key={i}>{part.text}</span>
          ) : part.kind === 'added' ? (
            <ins key={i} className="rounded bg-green-100 text-green-900 no-underline">
              {part.text}
            </ins>
          ) : (
            <del key={i} className="rounded bg-red-100 text-red-800">
              {part.text}
            </del>
          ),
        )}
      </div>
    </div>
  );
}

function VisualDiffView({ loaded, page }: { loaded: Loaded; page: number }) {
  const aRef = useRef<HTMLCanvasElement>(null);
  const bRef = useRef<HTMLCanvasElement>(null);
  const diffRef = useRef<HTMLCanvasElement>(null);
  const [ratio, setRatio] = useState<number | null>(null);
  const [error, setError] = useState('');

  useEffect(() => {
    let cancelled = false;
    setRatio(null);
    setError('');
    (async () => {
      try {
        const a = aRef.current;
        const b = bRef.current;
        const d = diffRef.current;
        if (!a || !b || !d) return;
        // The original's page proportions set the canvas size; the other file is fit to the same width.
        const base = page <= loaded.a.doc.numPages ? await loaded.a.doc.getPage(page) : await loaded.b.doc.getPage(page);
        const unit = base.getViewport({ scale: 1 });
        const width = PREVIEW_WIDTH;
        const height = Math.round((unit.height / unit.width) * width);
        await renderInto(a, loaded.a.doc, page, width, height);
        await renderInto(b, loaded.b.doc, page, width, height);
        if (cancelled) return;
        const aData = a.getContext('2d')!.getImageData(0, 0, width, height);
        const bData = b.getContext('2d')!.getImageData(0, 0, width, height);
        const result = pixelDiff(aData.data, bData.data, width, height);
        d.width = width;
        d.height = height;
        d.getContext('2d')!.putImageData(new ImageData(result.overlay as Uint8ClampedArray<ArrayBuffer>, width, height), 0, 0);
        setRatio(result.changedRatio);
      } catch (err) {
        if (!cancelled) setError(toUserMessage(err));
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [loaded, page]);

  return (
    <div className="mt-3">
      {error && (
        <p role="alert" className="text-sm text-red-600">
          {error}
        </p>
      )}
      <p className="text-xs text-slate-500" data-testid="visual-summary">
        {ratio === null ? 'Rendering…' : ratio === 0 ? 'The two pages look identical.' : `${(ratio * 100).toFixed(2)}% of pixels differ (shown in red).`}
      </p>
      <div className="mt-2 grid grid-cols-1 gap-3 overflow-x-auto md:grid-cols-3">
        {[
          { label: 'Original', ref: aRef },
          { label: 'Other file', ref: bRef },
          { label: 'Differences', ref: diffRef },
        ].map(({ label, ref }) => (
          <figure key={label} className="min-w-0">
            <figcaption className="mb-1 text-xs font-medium text-slate-600">{label}</figcaption>
            <canvas ref={ref} data-testid={`visual-${label.toLowerCase().replace(' ', '-')}`} className="h-auto w-full rounded border border-slate-200 bg-white" />
          </figure>
        ))}
      </div>
    </div>
  );
}
