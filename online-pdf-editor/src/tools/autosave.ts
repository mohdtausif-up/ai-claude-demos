/**
 * Wires the document store to the draft store: after edits settle, the draft
 * is written to IndexedDB; export and closing clear it. Opt-out via the
 * "Autosave" toggle (a local setting — nothing leaves the browser either way).
 */
import { create } from 'zustand';
import { clearDraft, createDraftWriter, loadDraft, loadDraftSummary, type DraftSummary } from '../lib/draftStore';
import { useDocumentStore } from '../store/documentStore';
import { useUiStore } from '../store/uiStore';

const SETTING_KEY = 'clientpdf.autosave';
const DEBOUNCE_MS = 1500;

function readSetting(): boolean {
  try {
    return localStorage.getItem(SETTING_KEY) !== 'off';
  } catch {
    return true;
  }
}

interface AutosaveStore {
  enabled: boolean;
  /** Epoch ms of the last successful save of the open document, or null. */
  lastSavedAt: number | null;
  /** A draft left by a previous session, offered for recovery on the landing page. */
  pending: DraftSummary | null;
  setEnabled(enabled: boolean): void;
}

export const useAutosaveStore = create<AutosaveStore>((set) => ({
  enabled: readSetting(),
  lastSavedAt: null,
  pending: null,
  setEnabled: (enabled) => {
    try {
      localStorage.setItem(SETTING_KEY, enabled ? 'on' : 'off');
    } catch {
      // The setting just won't persist.
    }
    set({ enabled });
    if (!enabled) void discardDraft();
  },
}));

const writer = createDraftWriter();
let timer: ReturnType<typeof setTimeout> | undefined;
let started = false;
let warned = false;

async function flush(): Promise<void> {
  const { doc, fileName, past } = useDocumentStore.getState();
  if (!doc || past.length === 0 || !useAutosaveStore.getState().enabled) return;
  try {
    await writer.save(doc, fileName);
    useAutosaveStore.setState({ lastSavedAt: Date.now() });
  } catch (err) {
    console.warn('Draft autosave failed', err);
    if (!warned) {
      warned = true;
      useUiStore.getState().toast('info', "Couldn't autosave a draft (browser storage may be full or blocked). Download your work to keep it.");
    }
  }
}

/** Call once at startup: begins watching edits, and looks for a draft left by a previous session. */
export function startAutosave(): void {
  if (started) return;
  started = true;
  if (useAutosaveStore.getState().enabled) void loadDraftSummary().then((pending) => useAutosaveStore.setState({ pending }));

  useDocumentStore.subscribe((state, prev) => {
    if (state.doc === prev.doc) return;
    clearTimeout(timer);
    if (state.doc && state.past.length > 0) timer = setTimeout(() => void flush(), DEBOUNCE_MS);
  });
}

/** Deletes the stored draft (after export, on close, or on request). */
export async function discardDraft(): Promise<void> {
  clearTimeout(timer);
  writer.forget();
  await clearDraft();
  useAutosaveStore.setState({ pending: null, lastSavedAt: null });
}

/** Restores the pending draft as the open document. Returns false if it can't be read back completely. */
export async function restoreDraft(): Promise<boolean> {
  const draft = await loadDraft();
  if (!draft) {
    useUiStore.getState().toast('error', 'That draft could not be restored — it is incomplete. It has been discarded.');
    await discardDraft();
    return false;
  }
  useDocumentStore.getState().open(draft.doc, draft.fileName);
  useUiStore.getState().reset();
  useUiStore.getState().goToPage(draft.doc.pages[0].id);
  useAutosaveStore.setState({ pending: null });
  useUiStore.getState().toast('success', `Restored your draft of ${draft.fileName}.`);
  return true;
}
