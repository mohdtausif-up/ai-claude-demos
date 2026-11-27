/**
 * Saved tool presets (PRD §5.10): named design settings (watermark / page
 * numbers / header-footer / background) kept in localStorage so a recurring
 * look can be re-applied in one click. Only settings are stored — never any
 * document content — and everything stays on this device.
 */
import { DEFAULT_DESIGN_SETTINGS, type DesignSettings } from './design';

const KEY = 'clientpdf.designPresets.v1';

export interface DesignPreset {
  name: string;
  settings: DesignSettings;
}

type StorageLike = Pick<Storage, 'getItem' | 'setItem'>;

function defaultStorage(): StorageLike | null {
  try {
    return typeof localStorage === 'undefined' ? null : localStorage;
  } catch {
    return null; // storage blocked (private mode / cookies disabled)
  }
}

/** Fills any section/field missing from an older or hand-edited preset with the defaults. */
export function normalizeSettings(raw: Partial<DesignSettings> | undefined): DesignSettings {
  const d = DEFAULT_DESIGN_SETTINGS;
  return {
    watermark: { ...d.watermark, ...raw?.watermark },
    pageNumbers: { ...d.pageNumbers, ...raw?.pageNumbers },
    headerFooter: { ...d.headerFooter, ...raw?.headerFooter },
    background: { ...d.background, ...raw?.background },
  };
}

export function listPresets(storage: StorageLike | null = defaultStorage()): DesignPreset[] {
  if (!storage) return [];
  try {
    const parsed: unknown = JSON.parse(storage.getItem(KEY) ?? '[]');
    if (!Array.isArray(parsed)) return [];
    return parsed
      .filter((p): p is { name: string; settings?: Partial<DesignSettings> } => typeof p?.name === 'string' && p.name.length > 0)
      .map((p) => ({ name: p.name, settings: normalizeSettings(p.settings) }));
  } catch {
    return [];
  }
}

/** Saves (or overwrites, by name) a preset. Returns false if storage is unavailable or full. */
export function savePreset(name: string, settings: DesignSettings, storage: StorageLike | null = defaultStorage()): boolean {
  const trimmed = name.trim();
  if (!storage || !trimmed) return false;
  const others = listPresets(storage).filter((p) => p.name !== trimmed);
  try {
    storage.setItem(KEY, JSON.stringify([...others, { name: trimmed, settings }]));
    return true;
  } catch {
    return false;
  }
}

export function deletePreset(name: string, storage: StorageLike | null = defaultStorage()): boolean {
  if (!storage) return false;
  try {
    storage.setItem(KEY, JSON.stringify(listPresets(storage).filter((p) => p.name !== name)));
    return true;
  } catch {
    return false;
  }
}
