import { useState } from 'react';
import { OCR_LANGUAGES } from '../../lib/ocrClient';
import { reportError } from '../../tools/organize/actions';
import { exportAsDocx, exportAsText, exportPagesAsImages } from '../../tools/convert/actions';
import { runOcr } from '../../tools/ocr/actions';
import { compressDocument } from '../../tools/optimize/actions';
import { useDocumentStore } from '../../store/documentStore';
import { useUiStore } from '../../store/uiStore';
import CompareDialog from '../Compare/CompareDialog';
import Modal, { PrimaryButton, SecondaryButton } from '../common/Modal';
import PageScope, { ALL_PAGES, resolveScope, type PageScopeValue } from '../common/PageScope';

/** Hosts whichever tool dialog `uiStore.toolDialog` names. */
export default function ToolDialogs() {
  const dialog = useUiStore((s) => s.toolDialog);
  const close = useUiStore((s) => s.closeToolDialog);
  const pageCount = useDocumentStore((s) => s.doc?.pages.length ?? 0);
  if (!dialog || pageCount === 0) return null;

  switch (dialog) {
    case 'ocr':
      return <OcrDialog pageCount={pageCount} onClose={close} />;
    case 'to-image':
      return <ImageDialog pageCount={pageCount} onClose={close} />;
    case 'to-text':
      return <TextDialog pageCount={pageCount} onClose={close} />;
    case 'to-word':
      return <WordDialog pageCount={pageCount} onClose={close} />;
    case 'compress':
      return <CompressDialog onClose={close} />;
    case 'compare':
      return <CompareDialog onClose={close} />;
  }
}

function OcrDialog({ pageCount, onClose }: { pageCount: number; onClose: () => void }) {
  const [scope, setScope] = useState<PageScopeValue>(ALL_PAGES);
  const [languages, setLanguages] = useState<string[]>(['eng']);
  const [skipText, setSkipText] = useState(true);

  const toggle = (code: string) => setLanguages((cur) => (cur.includes(code) ? cur.filter((c) => c !== code) : [...cur, code]));

  const run = () => {
    try {
      const pages = resolveScope(scope, pageCount);
      onClose();
      void runOcr({ languages, pages, skipPagesWithText: skipText });
    } catch (err) {
      reportError(err);
    }
  };

  return (
    <Modal
      title="OCR — make scanned pages searchable"
      onClose={onClose}
      footer={
        <>
          <SecondaryButton onClick={onClose}>Cancel</SecondaryButton>
          <PrimaryButton onClick={run} disabled={languages.length === 0}>
            Recognize text & download
          </PrimaryButton>
        </>
      }
    >
      <p className="text-xs text-slate-500">
        Recognizes text on each page image and adds it as an invisible layer, so the PDF becomes searchable and selectable. The page images themselves are
        unchanged. Runs entirely in your browser; the language data ships with this app.
      </p>
      <fieldset className="mt-3 text-sm">
        <legend className="text-slate-600">Document language(s)</legend>
        <div className="mt-1 flex flex-wrap gap-x-4 gap-y-1">
          {OCR_LANGUAGES.map((l) => (
            <label key={l.code} className="flex items-center gap-1.5">
              <input type="checkbox" checked={languages.includes(l.code)} onChange={() => toggle(l.code)} />
              {l.label}
            </label>
          ))}
        </div>
        <p className="mt-1 text-xs text-slate-500">Pick every language that appears. Latin-script languages only.</p>
      </fieldset>
      <div className="mt-3">
        <PageScope value={scope} onChange={setScope} pageCount={pageCount} />
      </div>
      <label className="mt-3 flex items-center gap-1.5 text-sm">
        <input type="checkbox" checked={skipText} onChange={(e) => setSkipText(e.target.checked)} />
        Skip pages that already contain text
      </label>
      <p className="mt-2 text-xs text-slate-500">OCR takes a few seconds per page. You can cancel at any time.</p>
    </Modal>
  );
}

function ImageDialog({ pageCount, onClose }: { pageCount: number; onClose: () => void }) {
  const [scope, setScope] = useState<PageScopeValue>(ALL_PAGES);
  const [format, setFormat] = useState<'png' | 'jpeg'>('png');
  const [dpi, setDpi] = useState(150);
  const [quality, setQuality] = useState(0.92);

  const run = () => {
    try {
      const pages = resolveScope(scope, pageCount);
      onClose();
      void exportPagesAsImages({ pages, format, dpi, quality });
    } catch (err) {
      reportError(err);
    }
  };

  return (
    <Modal
      title="PDF to JPG / PNG"
      onClose={onClose}
      footer={
        <>
          <SecondaryButton onClick={onClose}>Cancel</SecondaryButton>
          <PrimaryButton onClick={run}>Convert & download</PrimaryButton>
        </>
      }
    >
      <p className="text-xs text-slate-500">One image per page. Several pages are downloaded together as a ZIP.</p>
      <div className="mt-3 flex flex-wrap items-center gap-4 text-sm">
        <label className="flex items-center gap-1.5">
          <span className="text-slate-600">Format</span>
          <select value={format} onChange={(e) => setFormat(e.target.value as 'png' | 'jpeg')} className="rounded border border-slate-200 px-1.5 py-1">
            <option value="png">PNG (lossless)</option>
            <option value="jpeg">JPG (smaller)</option>
          </select>
        </label>
        <label className="flex items-center gap-1.5">
          <span className="text-slate-600">Resolution</span>
          <select value={dpi} onChange={(e) => setDpi(Number(e.target.value))} className="rounded border border-slate-200 px-1.5 py-1">
            <option value={72}>72 dpi (screen)</option>
            <option value={150}>150 dpi</option>
            <option value={300}>300 dpi (print)</option>
          </select>
        </label>
      </div>
      {format === 'jpeg' && (
        <label className="mt-3 flex items-center gap-2 text-sm">
          <span className="text-slate-600">JPG quality</span>
          <input type="range" min={0.5} max={1} step={0.01} value={quality} onChange={(e) => setQuality(Number(e.target.value))} aria-label="JPG quality" />
          <span className="w-10 text-slate-500">{Math.round(quality * 100)}%</span>
        </label>
      )}
      <div className="mt-3">
        <PageScope value={scope} onChange={setScope} pageCount={pageCount} />
      </div>
    </Modal>
  );
}

function TextDialog({ pageCount, onClose }: { pageCount: number; onClose: () => void }) {
  const [scope, setScope] = useState<PageScopeValue>(ALL_PAGES);
  const [markers, setMarkers] = useState(true);

  const run = () => {
    try {
      const pages = resolveScope(scope, pageCount);
      onClose();
      void exportAsText({ pages, pageMarkers: markers });
    } catch (err) {
      reportError(err);
    }
  };

  return (
    <Modal
      title="PDF to text"
      onClose={onClose}
      footer={
        <>
          <SecondaryButton onClick={onClose}>Cancel</SecondaryButton>
          <PrimaryButton onClick={run}>Extract & download .txt</PrimaryButton>
        </>
      }
    >
      <p className="text-xs text-slate-500">Extracts the selectable text. Scanned pages have none — run OCR first.</p>
      <div className="mt-3">
        <PageScope value={scope} onChange={setScope} pageCount={pageCount} />
      </div>
      <label className="mt-3 flex items-center gap-1.5 text-sm">
        <input type="checkbox" checked={markers} onChange={(e) => setMarkers(e.target.checked)} />
        Add “--- Page N ---” separators
      </label>
    </Modal>
  );
}

function WordDialog({ pageCount, onClose }: { pageCount: number; onClose: () => void }) {
  const [scope, setScope] = useState<PageScopeValue>(ALL_PAGES);

  const run = () => {
    try {
      const pages = resolveScope(scope, pageCount);
      onClose();
      void exportAsDocx({ pages });
    } catch (err) {
      reportError(err);
    }
  };

  return (
    <Modal
      title="PDF to Word (.docx)"
      onClose={onClose}
      footer={
        <>
          <SecondaryButton onClick={onClose}>Cancel</SecondaryButton>
          <PrimaryButton onClick={run}>Convert & download .docx</PrimaryButton>
        </>
      }
    >
      <p role="note" className="rounded-md bg-amber-50 p-2 text-xs text-amber-900">
        <strong>Best effort — layout may not be preserved.</strong> Only the text is converted: paragraphs and large headings are detected, but images, tables,
        columns, fonts and exact positioning are not reproduced. Scanned pages need OCR first.
      </p>
      <div className="mt-3">
        <PageScope value={scope} onChange={setScope} pageCount={pageCount} />
      </div>
    </Modal>
  );
}

const SIZE_LIMITS: { label: string; value: number | null }[] = [
  { label: 'Keep original size', value: null },
  { label: 'Max 2000 px', value: 2000 },
  { label: 'Max 1600 px', value: 1600 },
  { label: 'Max 1200 px', value: 1200 },
  { label: 'Max 800 px', value: 800 },
];

function CompressDialog({ onClose }: { onClose: () => void }) {
  const [quality, setQuality] = useState(0.6);
  const [maxDimension, setMaxDimension] = useState<number | null>(1600);

  const run = () => {
    onClose();
    void compressDocument({ quality, maxDimension });
  };

  return (
    <Modal
      title="Compress PDF"
      onClose={onClose}
      footer={
        <>
          <SecondaryButton onClick={onClose}>Cancel</SecondaryButton>
          <PrimaryButton onClick={run}>Compress & download</PrimaryButton>
        </>
      }
    >
      <p className="text-xs text-slate-500">
        Re-encodes the embedded images as JPEG at the quality below (and optionally shrinks large ones). Text, fonts and vector graphics are untouched, so
        mostly-text PDFs won’t get much smaller. An image is only replaced when the result is smaller. This is not Ghostscript-grade compression.
      </p>
      <label className="mt-3 flex items-center gap-2 text-sm">
        <span className="w-24 text-slate-600">Image quality</span>
        <input type="range" min={0.2} max={0.95} step={0.05} value={quality} onChange={(e) => setQuality(Number(e.target.value))} aria-label="Image quality" />
        <span className="w-10 text-slate-500">{Math.round(quality * 100)}%</span>
      </label>
      <label className="mt-3 flex items-center gap-2 text-sm">
        <span className="w-24 text-slate-600">Image size</span>
        <select
          value={maxDimension ?? ''}
          onChange={(e) => setMaxDimension(e.target.value === '' ? null : Number(e.target.value))}
          className="rounded border border-slate-200 px-1.5 py-1"
          aria-label="Maximum image size"
        >
          {SIZE_LIMITS.map((o) => (
            <option key={o.label} value={o.value ?? ''}>
              {o.label}
            </option>
          ))}
        </select>
      </label>
    </Modal>
  );
}
