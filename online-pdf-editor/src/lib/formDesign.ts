/**
 * Form field *designer*: adding brand-new AcroForm fields (text, checkbox,
 * radio, dropdown) to pages, as opposed to formFields.ts which only reads and
 * fills fields a PDF already has.
 *
 * Designed fields live on their PageRef (`designFields`) in the same
 * fractional, un-rotated page space annotations use, so they move through
 * undo/redo, crop, rotate and resize exactly like links do. They're created
 * for real (via pdf-lib's form API) at export time, *after* any existing
 * fields have been reconciled — see pdfBuild.ts.
 */
import { PDFCheckBox, PDFDropdown, PDFRadioGroup, PDFTextField, rgb, type PDFDocument, type PDFPage } from 'pdf-lib';
import { PdfError } from './errors';
import { fracRectToPdfBox, type PdfBox } from './geometry';
import type { DocState, FracRect, PageRef } from './pageModel';
import { finalBox } from './pdfAnnotObjects';

export type DesignedFieldType = 'text' | 'checkbox' | 'radio' | 'dropdown';

export interface DesignedField {
  id: string;
  type: DesignedFieldType;
  /** Field name; radio buttons that share a name form one group. */
  name: string;
  /** In the page's original, un-rotated, un-cropped space — same convention as AnnotationObject.rect. */
  rect: FracRect;
  /** Dropdown choices. */
  options?: string[];
  /** Radio: the value this button represents within its group. */
  optionValue?: string;
  multiline?: boolean;
  required?: boolean;
  /** Text: initial value. */
  defaultValue?: string;
}

export const FIELD_TYPE_LABEL: Record<DesignedFieldType, string> = {
  text: 'Text field',
  checkbox: 'Checkbox',
  radio: 'Radio button',
  dropdown: 'Dropdown',
};

/** Default size, in PDF points, for a field placed with a plain click instead of a drag. */
export const DEFAULT_FIELD_POINTS: Record<DesignedFieldType, { width: number; height: number }> = {
  text: { width: 160, height: 22 },
  checkbox: { width: 16, height: 16 },
  radio: { width: 16, height: 16 },
  dropdown: { width: 120, height: 22 },
};

let counter = 0;
export function newFieldId(): string {
  counter += 1;
  return `field-${Date.now().toString(36)}-${counter.toString(36)}-${Math.random().toString(36).slice(2, 7)}`;
}

/** Every field name already taken in the document: the source PDFs' own fields plus designed ones. */
function takenNames(state: DocState, ignoreId?: string): Map<string, DesignedFieldType | 'existing'> {
  const taken = new Map<string, DesignedFieldType | 'existing'>();
  for (const page of state.pages) {
    for (const f of page.base.fields) taken.set(f.name, 'existing');
    for (const f of page.designFields ?? []) if (f.id !== ignoreId) taken.set(f.name, taken.get(f.name) ?? f.type);
  }
  return taken;
}

/** Returns a message if `candidate` can't be added/renamed in `state`, else null. */
export function fieldProblem(state: DocState, candidate: Pick<DesignedField, 'id' | 'name' | 'type' | 'options' | 'optionValue'>): string | null {
  const name = candidate.name.trim();
  if (!name) return 'Give the field a name.';
  if (name.length > 100) return 'Field names can be at most 100 characters.';
  if (/[.\0]/.test(name)) return 'Field names cannot contain a period.';

  const existing = takenNames(state, candidate.id).get(name);
  if (existing === 'existing') return `"${name}" is already the name of a field in this PDF.`;
  if (existing && !(existing === 'radio' && candidate.type === 'radio')) return `"${name}" is already used by another field.`;

  if (candidate.type === 'dropdown' && (candidate.options ?? []).filter((o) => o.trim()).length === 0) return 'Add at least one dropdown option.';
  if (candidate.type === 'radio') {
    const value = candidate.optionValue?.trim();
    if (!value) return 'Give this radio button a value.';
    const clash = state.pages.some((p) => (p.designFields ?? []).some((f) => f.id !== candidate.id && f.type === 'radio' && f.name === name && f.optionValue?.trim() === value));
    if (clash) return `Another button in "${name}" already has the value "${value}".`;
  }
  return null;
}

/** First unused name like "Text1", "Checkbox2", "Group1". */
export function suggestFieldName(state: DocState, type: DesignedFieldType): string {
  const stem = { text: 'Text', checkbox: 'Checkbox', radio: 'Group', dropdown: 'Dropdown' }[type];
  const taken = takenNames(state);
  for (let i = 1; ; i++) {
    const candidate = `${stem}${i}`;
    if (!taken.has(candidate)) return candidate;
  }
}

/** Next unused "Option N" value within a radio group. */
export function suggestOptionValue(state: DocState, groupName: string): string {
  const used = new Set(state.pages.flatMap((p) => (p.designFields ?? []).filter((f) => f.type === 'radio' && f.name === groupName).map((f) => f.optionValue)));
  for (let i = 1; ; i++) if (!used.has(`Option ${i}`)) return `Option ${i}`;
}

export interface DesignedFieldPage {
  page: PDFPage;
  ref: PageRef;
  /** The page's crop box before this build's crop/resize transforms (see pdfBuild.ts). */
  originalBox: PdfBox;
}

const FIELD_STYLE = {
  borderColor: rgb(0.25, 0.25, 0.3),
  backgroundColor: rgb(0.93, 0.95, 1),
  borderWidth: 1,
};

/**
 * Creates real AcroForm fields for every designed field on the given pages.
 * Must run after crop/resize/rotation have been applied, and after existing
 * fields were registered (so name clashes are detected, not silently merged).
 */
export function addDesignedFields(doc: PDFDocument, pages: DesignedFieldPage[]): void {
  const form = doc.getForm();
  const radioGroups = new Map<string, PDFRadioGroup>();

  for (const { page, ref, originalBox } of pages) {
    const { box } = finalBox(originalBox, ref);
    for (const field of ref.designFields ?? []) {
      const r = fracRectToPdfBox(field.rect, box);
      // pdf-lib centres the border on the rectangle's edge, growing the widget by one border width;
      // inset by half of it so the widget occupies exactly the box the user drew.
      const bw = FIELD_STYLE.borderWidth;
      const placement = { x: r.x + bw / 2, y: r.y + bw / 2, width: Math.max(4, r.width - bw), height: Math.max(4, r.height - bw), ...FIELD_STYLE };
      try {
        switch (field.type) {
          case 'text': {
            const f: PDFTextField = form.createTextField(field.name);
            if (field.multiline) f.enableMultiline();
            if (field.required) f.enableRequired();
            if (field.defaultValue) f.setText(field.defaultValue);
            f.addToPage(page, placement);
            break;
          }
          case 'checkbox': {
            const f: PDFCheckBox = form.createCheckBox(field.name);
            if (field.required) f.enableRequired();
            f.addToPage(page, placement);
            break;
          }
          case 'radio': {
            let group = radioGroups.get(field.name);
            if (!group) {
              group = form.createRadioGroup(field.name);
              if (field.required) group.enableRequired();
              radioGroups.set(field.name, group);
            }
            group.addOptionToPage(field.optionValue?.trim() || 'Option', page, placement);
            break;
          }
          case 'dropdown': {
            const f: PDFDropdown = form.createDropdown(field.name);
            f.addOptions((field.options ?? []).map((o) => o.trim()).filter(Boolean));
            if (field.required) f.enableRequired();
            f.addToPage(page, placement);
            break;
          }
        }
      } catch (err) {
        if (err instanceof PdfError) throw err;
        throw new PdfError('build-failed', `The form field "${field.name}" couldn't be added — its name may clash with a field already in the PDF.`);
      }
    }
  }
  form.updateFieldAppearances();
}
