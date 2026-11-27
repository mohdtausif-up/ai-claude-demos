import { useRef, useState, type PointerEvent as ReactPointerEvent } from 'react';
import { canvasBoxToContentRect, contentRectToCanvasBox, type PixelBox } from '../../lib/annotateGeometry';
import { DEFAULT_FIELD_POINTS, fieldProblem, FIELD_TYPE_LABEL, newFieldId, suggestFieldName, suggestOptionValue, type DesignedField } from '../../lib/formDesign';
import { totalRotation } from '../../lib/geometry';
import type { PageRef } from '../../lib/pageModel';
import { useDocumentStore } from '../../store/documentStore';
import { useFormDesignerStore } from '../../store/formDesignerStore';
import { addDesignedField, updateDesignedField } from '../../tools/forms/commands';
import { runCommand } from '../../tools/organize/actions';

interface Props {
  page: PageRef;
  containerSize: { width: number; height: number };
}

type Handle = 'move' | 'nw' | 'ne' | 'sw' | 'se';

const MIN_PX = 8;

const HANDLES: { id: Exclude<Handle, 'move'>; className: string }[] = [
  { id: 'nw', className: 'left-0 top-0 -translate-x-1/2 -translate-y-1/2 cursor-nwse-resize' },
  { id: 'ne', className: 'right-0 top-0 translate-x-1/2 -translate-y-1/2 cursor-nesw-resize' },
  { id: 'sw', className: 'left-0 bottom-0 -translate-x-1/2 translate-y-1/2 cursor-nesw-resize' },
  { id: 'se', className: 'right-0 bottom-0 translate-x-1/2 translate-y-1/2 cursor-nwse-resize' },
];

const TYPE_ICON: Record<DesignedField['type'], string> = { text: 'T', checkbox: '☑', radio: '◉', dropdown: '▾' };

function clampBox(box: PixelBox, size: { width: number; height: number }): PixelBox {
  const width = Math.min(size.width, Math.max(MIN_PX, box.width));
  const height = Math.min(size.height, Math.max(MIN_PX, box.height));
  return {
    width,
    height,
    left: Math.min(size.width - width, Math.max(0, box.left)),
    top: Math.min(size.height - height, Math.max(0, box.top)),
  };
}

/**
 * Form designer surface: drag on the page to place a field of the chosen type,
 * then move/resize it with the mouse. Fields are plain HTML boxes (no Fabric
 * needed — they're rectangles); the persisted model is `PageRef.designFields`
 * in fractional page space, so everything goes through undo/redo.
 */
export default function FieldDesignerOverlay({ page, containerSize }: Props) {
  const tool = useFormDesignerStore((s) => s.tool);
  const selectedId = useFormDesignerStore((s) => s.selectedId);
  const select = useFormDesignerStore((s) => s.select);
  const setTool = useFormDesignerStore((s) => s.setTool);
  const rotation = totalRotation(page);
  const fields = page.designFields ?? [];

  const [gesture, setGesture] = useState<
    | { kind: 'create'; startX: number; startY: number; box: PixelBox }
    | { kind: 'edit'; id: string; handle: Handle; startX: number; startY: number; start: PixelBox; box: PixelBox }
    | null
  >(null);
  const layerRef = useRef<HTMLDivElement>(null);

  const toLocal = (e: ReactPointerEvent) => {
    const r = layerRef.current!.getBoundingClientRect();
    return { x: e.clientX - r.left, y: e.clientY - r.top };
  };

  const place = (box: PixelBox, type: DesignedField['type']) => {
    const state = useDocumentStore.getState().doc!;
    // A new radio button joins the last-used radio group while that group still exists; rename it to start another.
    const group = useFormDesignerStore.getState().radioGroup;
    const groupStillExists = group !== null && state.pages.some((p) => p.designFields?.some((f) => f.type === 'radio' && f.name === group));
    const name = type === 'radio' && groupStillExists ? group : suggestFieldName(state, type);
    const field: DesignedField = {
      id: newFieldId(),
      type,
      name,
      rect: canvasBoxToContentRect(box, rotation, containerSize),
      ...(type === 'dropdown' ? { options: ['Option 1', 'Option 2'] } : {}),
      ...(type === 'radio' ? { optionValue: suggestOptionValue(state, name) } : {}),
    };
    if (fieldProblem(state, field)) return; // can't happen with a freshly suggested name, but never add an invalid field
    if (runCommand(addDesignedField(page.id, field))) {
      setTool('select'); // clears the selection, so select the new field after
      select(field.id);
      if (type === 'radio') useFormDesignerStore.getState().setRadioGroup(name);
    }
  };

  const onLayerDown = (e: ReactPointerEvent) => {
    if (tool === 'select') {
      select(null);
      return;
    }
    e.preventDefault();
    (e.currentTarget as Element).setPointerCapture(e.pointerId);
    const { x, y } = toLocal(e);
    setGesture({ kind: 'create', startX: x, startY: y, box: { left: x, top: y, width: 0, height: 0 } });
  };

  const onFieldDown = (field: DesignedField, handle: Handle) => (e: ReactPointerEvent) => {
    if (tool !== 'select') return;
    e.preventDefault();
    e.stopPropagation();
    (e.currentTarget as Element).setPointerCapture(e.pointerId);
    select(field.id);
    if (field.type === 'radio') useFormDesignerStore.getState().setRadioGroup(field.name);
    const start = contentRectToCanvasBox(field.rect, rotation, containerSize);
    setGesture({ kind: 'edit', id: field.id, handle, startX: e.clientX, startY: e.clientY, start, box: start });
  };

  const onMove = (e: ReactPointerEvent) => {
    if (!gesture) return;
    if (gesture.kind === 'create') {
      const { x, y } = toLocal(e);
      setGesture({
        ...gesture,
        box: { left: Math.min(gesture.startX, x), top: Math.min(gesture.startY, y), width: Math.abs(x - gesture.startX), height: Math.abs(y - gesture.startY) },
      });
      return;
    }
    const dx = e.clientX - gesture.startX;
    const dy = e.clientY - gesture.startY;
    let { left, top, width, height } = gesture.start;
    if (gesture.handle === 'move') {
      left += dx;
      top += dy;
    } else {
      if (gesture.handle.includes('w')) {
        left += dx;
        width -= dx;
      } else width += dx;
      if (gesture.handle.includes('n')) {
        top += dy;
        height -= dy;
      } else height += dy;
    }
    setGesture({ ...gesture, box: clampBox({ left, top, width, height }, containerSize) });
  };

  const onUp = () => {
    if (!gesture) return;
    if (gesture.kind === 'create' && tool !== 'select') {
      // A plain click (no real drag) places the field at its default size.
      const dragged = gesture.box.width >= MIN_PX && gesture.box.height >= MIN_PX;
      const scale = containerSize.width / (rotation % 180 === 0 ? page.base.width : page.base.height);
      const def = DEFAULT_FIELD_POINTS[tool];
      const box = dragged ? gesture.box : { left: gesture.startX, top: gesture.startY, width: def.width * scale, height: def.height * scale };
      place(clampBox(box, containerSize), tool);
    } else if (gesture.kind === 'edit') {
      const moved = gesture.box.left !== gesture.start.left || gesture.box.top !== gesture.start.top || gesture.box.width !== gesture.start.width || gesture.box.height !== gesture.start.height;
      if (moved) runCommand(updateDesignedField(page.id, gesture.id, { rect: canvasBoxToContentRect(gesture.box, rotation, containerSize) }, 'Move/resize form field'));
    }
    setGesture(null);
  };

  return (
    <div
      ref={layerRef}
      data-testid="field-designer"
      className={`absolute inset-0 ${tool === 'select' ? '' : 'cursor-crosshair'}`}
      onPointerDown={onLayerDown}
      onPointerMove={onMove}
      onPointerUp={onUp}
    >
      {fields.map((field) => {
        const editing = gesture?.kind === 'edit' && gesture.id === field.id ? gesture.box : null;
        const box = editing ?? contentRectToCanvasBox(field.rect, rotation, containerSize);
        const selected = field.id === selectedId;
        return (
          <div
            key={field.id}
            data-testid="designed-field"
            data-field-name={field.name}
            data-field-type={field.type}
            onPointerDown={onFieldDown(field, 'move')}
            style={{ left: box.left, top: box.top, width: box.width, height: box.height }}
            className={`absolute flex items-center gap-1 overflow-hidden border px-1 text-[11px] leading-none ${
              selected ? 'border-2 border-blue-600 bg-blue-100/80' : 'border-dashed border-blue-500 bg-blue-50/70'
            } ${tool === 'select' ? 'cursor-move' : ''}`}
            title={`${FIELD_TYPE_LABEL[field.type]}: ${field.name}`}
          >
            <span aria-hidden="true" className="shrink-0 font-bold text-blue-700">
              {TYPE_ICON[field.type]}
            </span>
            <span className="truncate text-slate-700">{field.type === 'radio' ? `${field.name} = ${field.optionValue}` : field.name}</span>
            {selected &&
              HANDLES.map((h) => (
                <span
                  key={h.id}
                  onPointerDown={onFieldDown(field, h.id)}
                  className={`absolute h-2.5 w-2.5 rounded-sm border border-blue-600 bg-white ${h.className}`}
                />
              ))}
          </div>
        );
      })}
      {gesture?.kind === 'create' && <div className="pointer-events-none absolute border border-dashed border-blue-600 bg-blue-200/40" style={gesture.box} />}
    </div>
  );
}
