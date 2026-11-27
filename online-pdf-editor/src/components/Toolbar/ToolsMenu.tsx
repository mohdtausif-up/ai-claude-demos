import { useEffect, useRef, useState } from 'react';
import { launchTool } from '../../tools/registry';

interface Entry {
  id: string;
  label: string;
  hint: string;
}

const GROUPS: { title: string; entries: Entry[] }[] = [
  {
    title: 'Convert',
    entries: [
      { id: 'pdf-to-image', label: 'PDF to JPG / PNG…', hint: 'Render pages to images' },
      { id: 'pdf-to-text', label: 'PDF to text…', hint: 'Extract selectable text' },
      { id: 'pdf-to-word', label: 'PDF to Word…', hint: 'Best effort, text only' },
    ],
  },
  {
    title: 'Optimize',
    entries: [
      { id: 'ocr', label: 'OCR (searchable PDF)…', hint: 'Recognize text in scanned pages' },
      { id: 'compress', label: 'Compress…', hint: 'Re-encode images smaller' },
      { id: 'extract-images', label: 'Extract all images', hint: 'Download every picture in the PDF' },
      { id: 'grayscale', label: 'Convert to grayscale…', hint: 'Rasterizes pages' },
      { id: 'compare', label: 'Compare with another PDF…', hint: 'Text and visual diff' },
    ],
  },
  {
    title: 'Forms',
    entries: [{ id: 'forms', label: 'Create form fields…', hint: 'Add text fields, checkboxes, radios, dropdowns' }],
  },
];

/** Drop-down for the dialog-driven tools that don't each warrant their own toolbar button. */
export default function ToolsMenu() {
  const [open, setOpen] = useState(false);
  const root = useRef<HTMLDivElement>(null);
  const trigger = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    if (!open) return;
    const onDown = (e: MouseEvent) => !root.current?.contains(e.target as Node) && setOpen(false);
    document.addEventListener('mousedown', onDown);
    return () => document.removeEventListener('mousedown', onDown);
  }, [open]);

  return (
    <div ref={root} className="relative" onKeyDown={(e) => e.key === 'Escape' && setOpen(false)}>
      <button
        ref={trigger}
        type="button"
        aria-haspopup="menu"
        aria-expanded={open}
        onClick={() => setOpen(!open)}
        className={`whitespace-nowrap rounded px-2 py-1.5 text-sm ${open ? 'bg-blue-100 font-medium text-blue-700' : 'text-slate-700 hover:bg-slate-100'}`}
      >
        🧰 Tools ▾
      </button>
      {open && (
        <div role="menu" className="absolute left-0 top-full z-40 mt-1 w-64 rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
          {GROUPS.map((group) => (
            <div key={group.title}>
              <p className="px-3 pb-0.5 pt-2 text-[11px] font-semibold uppercase tracking-wide text-slate-600">{group.title}</p>
              {group.entries.map((entry) => (
                <button
                  key={entry.id}
                  type="button"
                  role="menuitem"
                  title={entry.hint}
                  onClick={() => {
                    setOpen(false);
                    trigger.current?.focus(); // so a dialog opened next returns focus here when it closes
                    launchTool(entry.id);
                  }}
                  className="block w-full px-3 py-1.5 text-left text-sm text-slate-700 hover:bg-slate-100"
                >
                  {entry.label}
                </button>
              ))}
            </div>
          ))}
        </div>
      )}
    </div>
  );
}
