import { useEffect, useState } from 'react';
import { fieldProblem, FIELD_TYPE_LABEL, type DesignedField, type DesignedFieldType } from '../../lib/formDesign';
import { useDocumentStore } from '../../store/documentStore';
import { useFormDesignerStore, type DesignerTool } from '../../store/formDesignerStore';
import { useUiStore } from '../../store/uiStore';
import { removeDesignedField, updateDesignedField } from '../../tools/forms/commands';
import { runCommand } from '../../tools/organize/actions';

const PLACE_TOOLS: { id: DesignedFieldType; icon: string }[] = [
  { id: 'text', icon: 'T' },
  { id: 'checkbox', icon: '☑' },
  { id: 'radio', icon: '◉' },
  { id: 'dropdown', icon: '▾' },
];

/** Toolbar for the form field designer: pick a field type to place, then edit the selected field's properties. */
export default function FormDesignerToolbar() {
  const tool = useFormDesignerStore((s) => s.tool);
  const setTool = useFormDesignerStore((s) => s.setTool);
  const selectedId = useFormDesignerStore((s) => s.selectedId);
  const doc = useDocumentStore((s) => s.doc);

  let selected: { field: DesignedField; pageId: string } | null = null;
  for (const page of doc?.pages ?? []) {
    const field = page.designFields?.find((f) => f.id === selectedId);
    if (field) selected = { field, pageId: page.id };
  }
  const total = doc?.pages.reduce((n, p) => n + (p.designFields?.length ?? 0), 0) ?? 0;

  const hint =
    tool === 'select'
      ? total === 0
        ? 'Choose a field type, then click or drag on the page to place it.'
        : 'Click a field to edit it; drag to move, drag the corners to resize.'
      : tool === 'radio'
        ? 'Click or drag on the page to place a radio button. New buttons join the current group; rename a button’s group to start another.'
        : `Click or drag on the page to place a ${FIELD_TYPE_LABEL[tool].toLowerCase()}.`;

  return (
    <div className="border-b border-slate-200 bg-white px-3 py-2" data-testid="form-designer-toolbar">
      <div className="flex flex-wrap items-center gap-1">
        <span className="mr-1 text-sm font-medium text-slate-700">Create form</span>
        <PlaceButton active={tool === 'select'} onClick={() => setTool('select')} icon="↖" label="Select" hint="Move, resize or edit placed fields" />
        {PLACE_TOOLS.map((t) => (
          <PlaceButton key={t.id} active={tool === t.id} onClick={() => setTool(t.id as DesignerTool)} icon={t.icon} label={FIELD_TYPE_LABEL[t.id]} hint={`Place a ${FIELD_TYPE_LABEL[t.id].toLowerCase()}`} />
        ))}
        <button type="button" onClick={() => useUiStore.getState().setTool('organize')} className="ml-auto rounded px-2 py-1.5 text-sm text-slate-600 hover:bg-slate-100">
          Done
        </button>
      </div>
      <p className="mt-1 text-xs text-slate-500">
        {hint} The fields are added when you download the PDF, and stay fillable in any PDF reader. {total > 0 && `(${total} placed)`}
      </p>
      {selected && <FieldProperties key={selected.field.id} field={selected.field} pageId={selected.pageId} />}
    </div>
  );
}

function PlaceButton({ active, onClick, icon, label, hint }: { active: boolean; onClick: () => void; icon: string; label: string; hint: string }) {
  return (
    <button
      type="button"
      title={hint}
      onClick={onClick}
      className={`flex items-center gap-1 rounded px-2 py-1.5 text-sm ${active ? 'bg-blue-100 font-medium text-blue-700' : 'text-slate-700 hover:bg-slate-100'}`}
    >
      <span aria-hidden="true">{icon}</span>
      {label}
    </button>
  );
}

function FieldProperties({ field, pageId }: { field: DesignedField; pageId: string }) {
  const [name, setName] = useState(field.name);
  const [optionValue, setOptionValue] = useState(field.optionValue ?? '');
  const [options, setOptions] = useState((field.options ?? []).join('\n'));
  const [defaultValue, setDefaultValue] = useState(field.defaultValue ?? '');
  const [error, setError] = useState('');

  // Keep local edits in step with undo/redo changing the underlying field.
  useEffect(() => {
    setName(field.name);
    setOptionValue(field.optionValue ?? '');
    setOptions((field.options ?? []).join('\n'));
    setDefaultValue(field.defaultValue ?? '');
    setError('');
  }, [field.name, field.optionValue, field.options, field.defaultValue]);

  /** Validates against the whole document, then commits one undoable edit. */
  const commit = (patch: Partial<DesignedField>) => {
    const state = useDocumentStore.getState().doc!;
    const candidate = { ...field, ...patch };
    const problem = fieldProblem(state, candidate);
    if (problem) {
      setError(problem);
      return;
    }
    setError('');
    const changed = (Object.keys(patch) as (keyof DesignedField)[]).some((k) => JSON.stringify(field[k]) !== JSON.stringify(patch[k]));
    if (changed) runCommand(updateDesignedField(pageId, field.id, patch));
  };

  const remove = () => {
    runCommand(removeDesignedField(pageId, field.id));
    useFormDesignerStore.getState().select(null);
  };

  const input = 'rounded border border-slate-300 px-2 py-1 text-sm';
  return (
    <div className="mt-2 flex flex-wrap items-start gap-3 border-t border-slate-100 pt-2 text-sm" data-testid="field-properties">
      <label className="flex items-center gap-1.5">
        <span className="text-slate-600">{field.type === 'radio' ? 'Group name' : 'Name'}</span>
        <input
          aria-label="Field name"
          value={name}
          onChange={(e) => setName(e.target.value)}
          onBlur={() => commit({ name: name.trim() })}
          onKeyDown={(e) => e.key === 'Enter' && (e.target as HTMLInputElement).blur()}
          className={`${input} w-40`}
        />
      </label>

      {field.type === 'radio' && (
        <label className="flex items-center gap-1.5">
          <span className="text-slate-600">Button value</span>
          <input
            aria-label="Radio button value"
            value={optionValue}
            onChange={(e) => setOptionValue(e.target.value)}
            onBlur={() => commit({ optionValue: optionValue.trim() })}
            onKeyDown={(e) => e.key === 'Enter' && (e.target as HTMLInputElement).blur()}
            className={`${input} w-32`}
          />
        </label>
      )}

      {field.type === 'dropdown' && (
        <label className="flex items-start gap-1.5">
          <span className="pt-1 text-slate-600">Options (one per line)</span>
          <textarea
            aria-label="Dropdown options"
            value={options}
            rows={3}
            onChange={(e) => setOptions(e.target.value)}
            onBlur={() => commit({ options: options.split('\n').map((o) => o.trim()).filter(Boolean) })}
            className={`${input} w-40`}
          />
        </label>
      )}

      {field.type === 'text' && (
        <>
          <label className="flex items-center gap-1.5">
            <span className="text-slate-600">Default text</span>
            <input aria-label="Default text" value={defaultValue} onChange={(e) => setDefaultValue(e.target.value)} onBlur={() => commit({ defaultValue })} className={`${input} w-40`} />
          </label>
          <label className="flex items-center gap-1.5">
            <input type="checkbox" checked={!!field.multiline} onChange={(e) => commit({ multiline: e.target.checked })} />
            Multi-line
          </label>
        </>
      )}

      <label className="flex items-center gap-1.5">
        <input type="checkbox" checked={!!field.required} onChange={(e) => commit({ required: e.target.checked })} />
        Required
      </label>

      <button type="button" onClick={remove} className="rounded px-2 py-1 text-sm text-red-600 hover:bg-red-50">
        Delete field
      </button>
      {error && (
        <p role="alert" className="basis-full text-xs text-red-600">
          {error}
        </p>
      )}
    </div>
  );
}
