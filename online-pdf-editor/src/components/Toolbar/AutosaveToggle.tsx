import { useAutosaveStore } from '../../tools/autosave';

/** Autosave on/off, with the time of the last save. Drafts live only in this browser's IndexedDB. */
export default function AutosaveToggle() {
  const enabled = useAutosaveStore((s) => s.enabled);
  const lastSavedAt = useAutosaveStore((s) => s.lastSavedAt);
  const setEnabled = useAutosaveStore((s) => s.setEnabled);

  return (
    <label
      className="flex items-center gap-1.5 whitespace-nowrap text-xs text-slate-600"
      title="Keeps a draft of your edits in this browser (IndexedDB) so an accidental tab close doesn't lose them. It never leaves your device and is deleted when you download or close the document."
    >
      <input type="checkbox" checked={enabled} onChange={(e) => setEnabled(e.target.checked)} />
      Autosave
      {enabled && lastSavedAt && <span data-testid="autosave-status">· saved {new Date(lastSavedAt).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}</span>}
    </label>
  );
}
