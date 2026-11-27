/** Undoable edits to AcroForm field values and the flatten-on-export toggle. */
import type { DesignedField } from '../../lib/formDesign';
import type { FieldValue } from '../../lib/formFields';
import type { DocState } from '../../lib/pageModel';
import { makeCommand, type Command } from '../../store/history';

export function setFieldValue(name: string, value: FieldValue): Command {
  return makeCommand(`Fill "${name}"`, (state) => ({ ...state, formValues: { ...state.formValues, [name]: value } }));
}

export function setFlattenForms(flattenForms: boolean): Command {
  return makeCommand(flattenForms ? 'Flatten form fields on export' : 'Keep form fields fillable on export', (state) => ({ ...state, flattenForms }));
}

function updateFields(state: DocState, pageId: string, fn: (fields: DesignedField[]) => DesignedField[]): DocState {
  return { ...state, pages: state.pages.map((p) => (p.id === pageId ? { ...p, designFields: fn(p.designFields ?? []) } : p)) };
}

export function addDesignedField(pageId: string, field: DesignedField): Command {
  return makeCommand(`Add ${field.type} field "${field.name}"`, (state) => updateFields(state, pageId, (list) => [...list, field]));
}

/** One command per finished gesture or committed edit, not per keystroke/frame. */
export function updateDesignedField(pageId: string, id: string, patch: Partial<DesignedField>, label = 'Edit form field'): Command {
  return makeCommand(label, (state) => updateFields(state, pageId, (list) => list.map((f) => (f.id === id ? { ...f, ...patch } : f))));
}

export function removeDesignedField(pageId: string, id: string): Command {
  return makeCommand('Delete form field', (state) => updateFields(state, pageId, (list) => list.filter((f) => f.id !== id)));
}
