import { describe, expect, it } from 'vitest';
import { DEFAULT_DESIGN_SETTINGS } from '../design';
import { clearDraft, createDraftWriter, loadDraft, loadDraftSummary, type KV } from '../draftStore';
import type { DocState } from '../pageModel';
import { makeSourceWithRefs } from './fixtures';

function memoryKV() {
  const data = new Map<string, unknown>();
  const sets: string[] = [];
  const kv: KV = {
    get: async (k) => data.get(k),
    set: async (k, v) => void (sets.push(k), data.set(k, structuredClone(v))),
    del: async (k) => void data.delete(k),
    keys: async () => [...data.keys()],
  };
  return { kv, data, sets };
}

async function docWith(ids: string[]): Promise<DocState> {
  const sources: DocState['sources'] = {};
  const pages: DocState['pages'] = [];
  for (const id of ids) {
    const { source, refs } = await makeSourceWithRefs(id, [[300, 400], [300, 400]]);
    sources[id] = source;
    pages.push(...refs);
  }
  return { sources, pages, design: DEFAULT_DESIGN_SETTINGS, formValues: { name: 'Ada' }, flattenForms: true };
}

describe('draft store', () => {
  it('round-trips a document: pages, edits, settings and the source bytes', async () => {
    const { kv } = memoryKV();
    const doc = await docWith(['a']);
    doc.pages[0] = { ...doc.pages[0], rotation: 90, annotations: [{ id: 'x', type: 'whiteout', rect: { left: 0, top: 0, width: 0.5, height: 0.5 }, opacity: 1 } as never] };
    await createDraftWriter(kv).save(doc, 'report.pdf', 1234);

    expect(await loadDraftSummary(kv)).toEqual({ fileName: 'report.pdf', savedAt: 1234, pageCount: 2 });
    const restored = (await loadDraft(kv))!;
    expect(restored.fileName).toBe('report.pdf');
    expect(restored.doc.pages).toEqual(doc.pages);
    expect(restored.doc.formValues).toEqual({ name: 'Ada' });
    expect(restored.doc.flattenForms).toBe(true);
    expect([...restored.doc.sources.a.bytes]).toEqual([...doc.sources.a.bytes]);
  });

  it('writes each source once, then only the small record on later saves', async () => {
    const { kv, sets } = memoryKV();
    const writer = createDraftWriter(kv);
    const doc = await docWith(['a', 'b']);
    await writer.save(doc, 'x.pdf');
    await writer.save({ ...doc, flattenForms: false }, 'x.pdf');
    await writer.save(doc, 'x.pdf');
    expect(sets.filter((k) => k.startsWith('draft-src-')).sort()).toEqual(['draft-src-a', 'draft-src-b']);
    expect(sets.filter((k) => k === 'draft-meta')).toHaveLength(3);
  });

  it('drops stored sources that no page refers to any more', async () => {
    const { kv, data } = memoryKV();
    const writer = createDraftWriter(kv);
    const doc = await docWith(['a', 'b']);
    await writer.save(doc, 'x.pdf');
    await writer.save({ ...doc, pages: doc.pages.filter((p) => p.source.kind === 'pdf' && p.source.docId === 'a') }, 'x.pdf');
    expect([...data.keys()].sort()).toEqual(['draft-meta', 'draft-src-a']);
  });

  it('never half-restores: a missing source makes the whole draft unreadable', async () => {
    const { kv, data } = memoryKV();
    await createDraftWriter(kv).save(await docWith(['a', 'b']), 'x.pdf');
    data.delete('draft-src-b');
    expect(await loadDraft(kv)).toBeNull();
  });

  it('ignores records from an unknown version or shape, and survives a broken store', async () => {
    const { kv, data } = memoryKV();
    data.set('draft-meta', { version: 99, fileName: 'x', pages: [], sourceIds: [] });
    expect(await loadDraftSummary(kv)).toBeNull();
    expect(await loadDraft(kv)).toBeNull();
    const broken: KV = { get: async () => Promise.reject(new Error('blocked')), set: async () => undefined, del: async () => undefined, keys: async () => [] };
    expect(await loadDraftSummary(broken)).toBeNull();
    expect(await loadDraft(broken)).toBeNull();
  });

  it('clearDraft removes the record and every stored source, leaving unrelated keys alone', async () => {
    const { kv, data } = memoryKV();
    await createDraftWriter(kv).save(await docWith(['a']), 'x.pdf');
    data.set('something-else', 1);
    await clearDraft(kv);
    expect([...data.keys()]).toEqual(['something-else']);
    expect(await loadDraftSummary(kv)).toBeNull();
  });
});
