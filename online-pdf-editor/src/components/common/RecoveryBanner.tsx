import { useState } from 'react';
import { discardDraft, restoreDraft, useAutosaveStore } from '../../tools/autosave';

/** Landing-page offer to bring back a draft that was autosaved before the tab was closed. */
export default function RecoveryBanner() {
  const pending = useAutosaveStore((s) => s.pending);
  const [busy, setBusy] = useState(false);
  if (!pending) return null;

  return (
    <div role="region" aria-label="Recover unsaved work" className="mt-6 flex flex-wrap items-center gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950">
      <p className="min-w-0 flex-1">
        <strong>Unsaved work found.</strong> Your draft of <em className="break-all">{pending.fileName}</em> ({pending.pageCount} page{pending.pageCount === 1 ? '' : 's'}), last
        autosaved {new Date(pending.savedAt).toLocaleString()}, is stored only in this browser.
      </p>
      <button
        type="button"
        disabled={busy}
        onClick={async () => {
          setBusy(true);
          await restoreDraft();
          setBusy(false);
        }}
        className="rounded-md bg-blue-600 px-3 py-1.5 font-medium text-white hover:bg-blue-700 disabled:opacity-50"
      >
        Restore draft
      </button>
      <button type="button" disabled={busy} onClick={() => void discardDraft()} className="rounded-md px-3 py-1.5 font-medium text-amber-950 hover:bg-amber-100">
        Discard
      </button>
    </div>
  );
}
