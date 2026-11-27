import { create } from 'zustand';
import type { DesignedFieldType } from '../lib/formDesign';

export type DesignerTool = 'select' | DesignedFieldType;

interface FormDesignerStore {
  tool: DesignerTool;
  selectedId: string | null;
  /** The radio group new radio buttons are added to (the last one placed or selected). */
  radioGroup: string | null;
  setTool(tool: DesignerTool): void;
  select(id: string | null): void;
  setRadioGroup(name: string | null): void;
}

export const useFormDesignerStore = create<FormDesignerStore>((set) => ({
  tool: 'select',
  selectedId: null,
  radioGroup: null,
  setTool: (tool) => set({ tool, selectedId: null }),
  select: (selectedId) => set({ selectedId }),
  setRadioGroup: (radioGroup) => set({ radioGroup }),
}));
