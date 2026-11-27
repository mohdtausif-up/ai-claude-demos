/**
 * Maps a tool id (from the landing-page cards or the Tools menu) to what it
 * does once a document is open: open a dialog, switch the editor tool, or
 * run an action directly.
 */
import { useDocumentStore } from '../store/documentStore';
import { useUiStore, type ToolDialogId } from '../store/uiStore';
import { convertToGrayscale, extractAllImages } from './optimize/actions';

const DIALOG_TOOLS: Record<string, ToolDialogId> = {
  ocr: 'ocr',
  'pdf-to-image': 'to-image',
  'pdf-to-text': 'to-text',
  'pdf-to-word': 'to-word',
  compress: 'compress',
  compare: 'compare',
};

/** Tool ids that need a document first and so can be queued from a landing-page card. */
export function isLaunchable(id: string): boolean {
  return id in DIALOG_TOOLS || id === 'extract-images' || id === 'grayscale' || id === 'forms' || id === 'fill' || id === 'text' || id === 'draw' || id === 'markup' || id === 'redact' || id === 'links-notes' || id === 'signature';
}

export function launchTool(id: string): void {
  const ui = useUiStore.getState();
  const dialog = DIALOG_TOOLS[id];
  if (dialog) {
    ui.openToolDialog(dialog);
    return;
  }
  switch (id) {
    case 'extract-images':
      void extractAllImages();
      return;
    case 'grayscale':
      void convertToGrayscale();
      return;
    case 'forms':
      ui.setTool('design-form');
      return;
    case 'fill':
      if (useDocumentStore.getState().doc?.pages.some((p) => p.base.fields.length > 0)) ui.setTool('fill-form');
      else ui.toast('info', 'This document has no fillable form fields. Use "Create form" to add some.');
      return;
    case 'text':
    case 'draw':
    case 'markup':
    case 'redact':
    case 'links-notes':
    case 'signature':
      ui.setTool('annotate');
      return;
  }
}
