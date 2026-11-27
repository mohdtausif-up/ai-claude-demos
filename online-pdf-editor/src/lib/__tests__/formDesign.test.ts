import { PDFCheckBox, PDFDocument, PDFDropdown, PDFRadioGroup, PDFTextField } from 'pdf-lib';
import { describe, expect, it } from 'vitest';
import { DEFAULT_DESIGN_SETTINGS } from '../design';
import { fieldProblem, suggestFieldName, suggestOptionValue, type DesignedField } from '../formDesign';
import type { DocState, PageRef } from '../pageModel';
import { buildPdf } from '../pdfBuild';
import { makeFormPdf, makeSource, makeSourceWithRefs } from './fixtures';
import { pageRefsForSource } from '../pageModel';
import { extractFormFields } from '../formFields';

const field = (over: Partial<DesignedField>): DesignedField => ({
  id: `f-${Math.random()}`,
  type: 'text',
  name: 'Name',
  rect: { left: 0.1, top: 0.1, width: 0.4, height: 0.05 },
  ...over,
});

const stateWith = (pages: PageRef[]): DocState => ({ sources: {}, pages, design: DEFAULT_DESIGN_SETTINGS, formValues: {}, flattenForms: false });

async function buildWith(fields: DesignedField[], opts: { crop?: boolean; resize?: boolean } = {}) {
  const { source, refs } = await makeSourceWithRefs('s', [[400, 600]]);
  const ref: PageRef = {
    ...refs[0],
    designFields: fields,
    crop: opts.crop ? { left: 0.25, top: 0.25, width: 0.5, height: 0.5 } : null,
    resize: opts.resize ? { width: 200, height: 300 } : null,
  };
  const bytes = await buildPdf({ s: source.bytes }, [ref]);
  return PDFDocument.load(bytes);
}

describe('buildPdf with designed fields', () => {
  it('creates real AcroForm fields of every type, placed where they were drawn', async () => {
    const out = await buildWith([
      field({ id: 'a', type: 'text', name: 'Full name', multiline: true, required: true, defaultValue: 'Ada' }),
      field({ id: 'b', type: 'checkbox', name: 'Agree', rect: { left: 0.1, top: 0.3, width: 0.04, height: 0.03 } }),
      field({ id: 'c', type: 'radio', name: 'Size', optionValue: 'Small', rect: { left: 0.1, top: 0.4, width: 0.04, height: 0.03 } }),
      field({ id: 'd', type: 'radio', name: 'Size', optionValue: 'Large', rect: { left: 0.3, top: 0.4, width: 0.04, height: 0.03 } }),
      field({ id: 'e', type: 'dropdown', name: 'Country', options: ['UK', 'US'], rect: { left: 0.1, top: 0.5, width: 0.3, height: 0.04 } }),
    ]);
    const form = out.getForm();
    expect(form.getFields().map((f) => f.getName()).sort()).toEqual(['Agree', 'Country', 'Full name', 'Size']);

    const text = form.getTextField('Full name');
    expect(text).toBeInstanceOf(PDFTextField);
    expect(text.isMultiline()).toBe(true);
    expect(text.isRequired()).toBe(true);
    expect(text.getText()).toBe('Ada');
    expect(form.getCheckBox('Agree')).toBeInstanceOf(PDFCheckBox);
    const radio = form.getRadioGroup('Size');
    expect(radio).toBeInstanceOf(PDFRadioGroup);
    expect(radio.getOptions()).toEqual(['Small', 'Large']);
    expect(radio.acroField.getWidgets()).toHaveLength(2);
    const dropdown = form.getDropdown('Country');
    expect(dropdown).toBeInstanceOf(PDFDropdown);
    expect(dropdown.getOptions()).toEqual(['UK', 'US']);

    // 400x600 page: left 0.1 -> x=40, width 0.4 -> 160; top 0.1/height 0.05 -> y = 600-60-30 = 510.
    const rect = text.acroField.getWidgets()[0].getRectangle();
    expect([rect.x, rect.y, rect.width, rect.height].map((v) => Math.round(v) + 0)).toEqual([40, 510, 160, 30]);
  });

  it('keeps fields aligned with the page when it is cropped', async () => {
    const out = await buildWith([field({ type: 'text', name: 'T', rect: { left: 0.3, top: 0.3, width: 0.2, height: 0.05 } })], { crop: true });
    const rect = out.getForm().getTextField('T').acroField.getWidgets()[0].getRectangle();
    // Crop box starts at (100, 150) in unrotated space; the field's absolute position is unchanged by cropping.
    expect(Math.round(rect.x)).toBe(120);
    expect(Math.round(rect.y)).toBe(600 - 180 - 30);
  });

  it('scales and offsets fields with a resized page', async () => {
    const out = await buildWith([field({ type: 'text', name: 'T', rect: { left: 0, top: 0, width: 0.5, height: 0.1 } })], { resize: true });
    const rect = out.getForm().getTextField('T').acroField.getWidgets()[0].getRectangle();
    // 400x600 fit into 200x300 -> scale 0.5, no offset.
    expect([rect.x, rect.y, rect.width, rect.height].map((v) => Math.round(v) + 0)).toEqual([0, 270, 100, 30]);
  });

  it('survives a round trip: re-importing the output finds the designed fields as fillable', async () => {
    const out = await buildWith([field({ type: 'checkbox', name: 'Agree' })]);
    const re = extractFormFields(out, out.getPages());
    expect(re[0].map((f) => [f.name, f.type])).toEqual([['Agree', 'checkbox']]);
  });

  it('does not disturb a form the PDF already had, and rejects a clashing name', async () => {
    const source = await makeSource('s', await makeFormPdf());
    const refs = pageRefsForSource(source);
    const ok = await buildPdf({ s: source.bytes }, [{ ...refs[0], designFields: [field({ type: 'text', name: 'extra' })] }]);
    const form = (await PDFDocument.load(ok)).getForm();
    expect(form.getFields().map((f) => f.getName()).sort()).toEqual(['agree', 'color', 'extra', 'name', 'size']);

    await expect(buildPdf({ s: source.bytes }, [{ ...refs[0], designFields: [field({ type: 'text', name: 'name' })] }])).rejects.toThrow(/"name" couldn't be added/);
  });
});

describe('fieldProblem / suggestions', () => {
  const pageWith = (fields: DesignedField[]): PageRef =>
    ({ id: 'p', source: { kind: 'blank' }, base: { width: 100, height: 100, rotation: 0, fields: [] }, rotation: 0, crop: null, resize: null, annotations: [], designFields: fields }) as PageRef;

  it('requires a unique, period-free name', () => {
    const state = stateWith([pageWith([field({ id: 'x', name: 'Taken' })])]);
    expect(fieldProblem(state, { id: 'n', name: '  ', type: 'text' })).toMatch(/name/i);
    expect(fieldProblem(state, { id: 'n', name: 'a.b', type: 'text' })).toMatch(/period/);
    expect(fieldProblem(state, { id: 'n', name: 'Taken', type: 'text' })).toMatch(/already used/);
    expect(fieldProblem(state, { id: 'x', name: 'Taken', type: 'text' })).toBeNull(); // renaming a field to its own name is fine
    expect(fieldProblem(state, { id: 'n', name: 'Fresh', type: 'text' })).toBeNull();
  });

  it('flags names that collide with a field the PDF already has', () => {
    const page = pageWith([]);
    page.base = { ...page.base, fields: [{ name: 'email', type: 'text', rect: { left: 0, top: 0, width: 1, height: 1 }, value: '', readOnly: false }] };
    expect(fieldProblem(stateWith([page]), { id: 'n', name: 'email', type: 'text' })).toMatch(/already the name of a field in this PDF/);
  });

  it('lets radio buttons share a name only with other radios, with distinct values', () => {
    const state = stateWith([pageWith([field({ id: 'r1', type: 'radio', name: 'G', optionValue: 'A' })])]);
    expect(fieldProblem(state, { id: 'r2', name: 'G', type: 'radio', optionValue: 'B' })).toBeNull();
    expect(fieldProblem(state, { id: 'r2', name: 'G', type: 'radio', optionValue: 'A' })).toMatch(/already has the value/);
    expect(fieldProblem(state, { id: 'r2', name: 'G', type: 'radio', optionValue: '' })).toMatch(/value/);
    expect(fieldProblem(state, { id: 't', name: 'G', type: 'text' })).toMatch(/already used/);
  });

  it('requires dropdown options', () => {
    const state = stateWith([pageWith([])]);
    expect(fieldProblem(state, { id: 'd', name: 'D', type: 'dropdown', options: [' ', ''] })).toMatch(/option/);
    expect(fieldProblem(state, { id: 'd', name: 'D', type: 'dropdown', options: ['One'] })).toBeNull();
  });

  it('suggests unused names and option values', () => {
    const state = stateWith([pageWith([field({ name: 'Text1' }), field({ type: 'radio', name: 'Group1', optionValue: 'Option 1' })])]);
    expect(suggestFieldName(state, 'text')).toBe('Text2');
    expect(suggestFieldName(state, 'checkbox')).toBe('Checkbox1');
    expect(suggestOptionValue(state, 'Group1')).toBe('Option 2');
    expect(suggestOptionValue(state, 'Other')).toBe('Option 1');
  });
});
