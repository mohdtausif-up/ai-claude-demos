/**
 * PDF comparison: a word-level text diff (jsdiff) and a pixel-level visual diff.
 * Both are pure so they can be unit-tested; rendering pages to pixels is the
 * caller's job (components/Compare/).
 */
import { diffWordsWithSpace } from 'diff';

export interface TextDiffPart {
  text: string;
  kind: 'same' | 'added' | 'removed';
}

export interface PageTextDiff {
  /** 1-based page number, same in both documents; a missing page counts as empty text. */
  page: number;
  parts: TextDiffPart[];
  added: number;
  removed: number;
  changed: boolean;
}

function wordCount(text: string): number {
  return text.split(/\s+/).filter(Boolean).length;
}

function normalize(text: string): string {
  return text.replace(/[ \t]+/g, ' ').replace(/\n{3,}/g, '\n\n').trim();
}

export function diffPageText(a: string, b: string): Omit<PageTextDiff, 'page'> {
  const parts: TextDiffPart[] = [];
  let added = 0;
  let removed = 0;
  for (const change of diffWordsWithSpace(a, b)) {
    if (change.added) {
      parts.push({ text: change.value, kind: 'added' });
      added += wordCount(change.value);
    } else if (change.removed) {
      parts.push({ text: change.value, kind: 'removed' });
      removed += wordCount(change.value);
    } else {
      parts.push({ text: change.value, kind: 'same' });
    }
  }
  return { parts, added, removed, changed: added + removed > 0 };
}

/** Diffs two documents' extracted per-page text, pairing pages by number. */
export function diffDocuments(pagesA: string[], pagesB: string[]): PageTextDiff[] {
  const count = Math.max(pagesA.length, pagesB.length);
  return Array.from({ length: count }, (_, i) => ({
    page: i + 1,
    ...diffPageText(normalize(pagesA[i] ?? ''), normalize(pagesB[i] ?? '')),
  }));
}

export interface PixelDiffResult {
  /** RGBA: unchanged pixels are a faded copy of the original, changed pixels are red. */
  overlay: Uint8ClampedArray;
  changedPixels: number;
  /** 0..1 fraction of pixels that differ. */
  changedRatio: number;
}

/**
 * Compares two same-sized RGBA buffers. A pixel counts as changed when any
 * channel differs by more than `threshold` (0-255), which absorbs the
 * anti-aliasing noise two separate renders of identical content produce.
 */
export function pixelDiff(
  a: Uint8ClampedArray | Uint8Array,
  b: Uint8ClampedArray | Uint8Array,
  width: number,
  height: number,
  threshold = 32,
): PixelDiffResult {
  const total = width * height;
  if (a.length < total * 4 || b.length < total * 4) throw new Error('Pixel buffers are smaller than the stated size.');
  const overlay = new Uint8ClampedArray(total * 4);
  let changed = 0;
  for (let i = 0; i < total; i++) {
    const o = i * 4;
    const diff = Math.max(Math.abs(a[o] - b[o]), Math.abs(a[o + 1] - b[o + 1]), Math.abs(a[o + 2] - b[o + 2]));
    if (diff > threshold) {
      changed++;
      overlay[o] = 220;
      overlay[o + 1] = 30;
      overlay[o + 2] = 30;
    } else {
      // Faded grayscale of the original so changes stand out against context.
      const gray = (a[o] * 0.299 + a[o + 1] * 0.587 + a[o + 2] * 0.114) * 0.25 + 191;
      overlay[o] = overlay[o + 1] = overlay[o + 2] = gray;
    }
    overlay[o + 3] = 255;
  }
  return { overlay, changedPixels: changed, changedRatio: total === 0 ? 0 : changed / total };
}
