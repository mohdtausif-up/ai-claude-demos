import { parsePageList } from '../../lib/pageRanges';

export interface PageScopeValue {
  mode: 'all' | 'range';
  range: string;
}

export const ALL_PAGES: PageScopeValue = { mode: 'all', range: '' };

/** Resolves the chosen scope to zero-based page positions. Throws RangeParseError for a bad range. */
export function resolveScope(scope: PageScopeValue, pageCount: number): number[] {
  if (scope.mode === 'all') return Array.from({ length: pageCount }, (_, i) => i);
  return [...new Set(parsePageList(scope.range, pageCount))].sort((a, b) => a - b);
}

/** "All pages" / "Pages: 1-3, 5" selector used by the OCR and conversion dialogs. */
export default function PageScope({ value, onChange, pageCount }: { value: PageScopeValue; onChange: (v: PageScopeValue) => void; pageCount: number }) {
  return (
    <fieldset className="text-sm">
      <legend className="text-slate-600">Pages</legend>
      <label className="mt-1 flex items-center gap-1.5">
        <input type="radio" name="page-scope" checked={value.mode === 'all'} onChange={() => onChange({ ...value, mode: 'all' })} />
        All pages ({pageCount})
      </label>
      <label className="mt-1 flex items-center gap-1.5">
        <input type="radio" name="page-scope" checked={value.mode === 'range'} onChange={() => onChange({ ...value, mode: 'range' })} />
        Only:
        <input
          aria-label="Page range"
          value={value.range}
          placeholder="e.g. 1-3, 5"
          onFocus={() => value.mode !== 'range' && onChange({ ...value, mode: 'range' })}
          onChange={(e) => onChange({ mode: 'range', range: e.target.value })}
          className="w-32 rounded border border-slate-300 px-2 py-0.5"
        />
      </label>
    </fieldset>
  );
}
