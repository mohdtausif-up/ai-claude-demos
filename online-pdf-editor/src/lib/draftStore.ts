/**
 * Draft autosave/recovery (PRD §6/§7: IndexedDB, survive an accidental tab
 * close, cleared after export or on request). Everything is stored in this
 * browser's own IndexedDB — nothing is sent anywhere.
 *
 * The document model makes this cheap: source PDFs are immutable, so each is
 * written once under its own key, and only the small page-list/settings
 * record is rewritten on every autosave.
 */
import { createStore, del, get, keys, set, type UseStore } from 'idb-keyval';
import type { DocState, PageRef, SourceDoc } from './pageModel';
import type { DesignSettings } from './design';
import type { FieldValue } from './formFields';

export interface KV {
  get(key: string): Promise<unknown>;
  set(key: string, value: unknown): Promise<void>;
  del(key: string): Promise<void>;
  keys(): Promise<string[]>;
}

let store: UseStore | null = null;
export const idbKV: KV = {
  get: (key) => get(key, (store ??= createStore('clientpdf', 'drafts'))),
  set: (key, value) => set(key, value, (store ??= createStore('clientpdf', 'drafts'))),
  del: (key) => del(key, (store ??= createStore('clientpdf', 'drafts'))),
  keys: async () => (await keys<string>((store ??= createStore('clientpdf', 'drafts')))).map(String),
};

const META_KEY = 'draft-meta';
const SOURCE_PREFIX = 'draft-src-';
const VERSION = 1;

interface DraftMeta {
  version: number;
  fileName: string;
  savedAt: number;
  pages: PageRef[];
  design: DesignSettings;
  formValues: Record<string, FieldValue>;
  flattenForms: boolean;
  sourceIds: string[];
}

export interface DraftSummary {
  fileName: string;
  savedAt: number;
  pageCount: number;
}

/** Ids of sources whose bytes are already stored, so autosaves after the first only write the small record. */
export function createDraftWriter(kv: KV = idbKV) {
  const written = new Set<string>();
  return {
    async save(doc: DocState, fileName: string, now = Date.now()): Promise<void> {
      const used = new Set<string>();
      for (const page of doc.pages) if (page.source.kind === 'pdf') used.add(page.source.docId);

      for (const id of used) {
        if (written.has(id)) continue;
        const source = doc.sources[id];
        if (!source) continue;
        await kv.set(SOURCE_PREFIX + id, { id: source.id, name: source.name, bytes: source.bytes, pages: source.pages } satisfies SourceDoc);
        written.add(id);
      }
      const meta: DraftMeta = {
        version: VERSION,
        fileName,
        savedAt: now,
        pages: doc.pages,
        design: doc.design,
        formValues: doc.formValues,
        flattenForms: doc.flattenForms,
        sourceIds: [...used],
      };
      await kv.set(META_KEY, meta);

      // Drop source bytes no page refers to any more (deleted pages, replaced files).
      for (const key of await kv.keys()) {
        if (key.startsWith(SOURCE_PREFIX) && !used.has(key.slice(SOURCE_PREFIX.length))) {
          await kv.del(key);
          written.delete(key.slice(SOURCE_PREFIX.length));
        }
      }
    },
    forget(): void {
      written.clear();
    },
  };
}

function isMeta(value: unknown): value is DraftMeta {
  const m = value as Partial<DraftMeta> | undefined;
  return !!m && m.version === VERSION && typeof m.fileName === 'string' && Array.isArray(m.pages) && Array.isArray(m.sourceIds);
}

export async function loadDraftSummary(kv: KV = idbKV): Promise<DraftSummary | null> {
  try {
    const meta = await kv.get(META_KEY);
    return isMeta(meta) && meta.pages.length > 0 ? { fileName: meta.fileName, savedAt: meta.savedAt, pageCount: meta.pages.length } : null;
  } catch {
    return null; // storage blocked or unreadable: behave as if there's no draft
  }
}

/** Reads the whole draft back, or null if anything it needs is missing (an incomplete draft is never half-restored). */
export async function loadDraft(kv: KV = idbKV): Promise<{ doc: DocState; fileName: string } | null> {
  try {
    const meta = await kv.get(META_KEY);
    if (!isMeta(meta)) return null;
    const sources: Record<string, SourceDoc> = {};
    for (const id of meta.sourceIds) {
      const source = (await kv.get(SOURCE_PREFIX + id)) as SourceDoc | undefined;
      if (!source || !(source.bytes instanceof Uint8Array)) return null;
      sources[id] = source;
    }
    const complete = meta.pages.every((p) => p.source.kind !== 'pdf' || sources[p.source.docId]);
    if (!complete) return null;
    return { fileName: meta.fileName, doc: { sources, pages: meta.pages, design: meta.design, formValues: meta.formValues, flattenForms: meta.flattenForms } };
  } catch {
    return null;
  }
}

export async function clearDraft(kv: KV = idbKV): Promise<void> {
  try {
    for (const key of await kv.keys()) if (key === META_KEY || key.startsWith(SOURCE_PREFIX)) await kv.del(key);
  } catch {
    // Nothing to clear if storage is unavailable.
  }
}
