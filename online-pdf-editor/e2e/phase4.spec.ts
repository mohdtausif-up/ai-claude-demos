import { expect, test, type Page } from '@playwright/test';
import { strFromU8, unzipSync } from 'fflate';
import { mkdtemp, readFile, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { decodePDFRawStream, PDFArray, PDFDocument, PDFName, PDFRawStream } from 'pdf-lib';
import { encodePng } from '../src/lib/pdfImage';
import { makeTestPdf } from './fixtures';

let dir: string;
let samplePath: string;
let imagePdfPath: string;
let pngPath: string;

/** Deterministic noise: Flate can't shrink it, JPEG can — so compression has something real to do. */
function noisyPng(size: number): Uint8Array {
  const data = new Uint8Array(size * size * 4);
  // xorshift32 — a real full-entropy stream (a multiplicative LCG loses its low bits in JS doubles and compresses well).
  let seed = 2463534242;
  const next = () => {
    seed ^= seed << 13;
    seed ^= seed >>> 17;
    seed ^= seed << 5;
    return seed >>> 0;
  };
  for (let i = 0; i < data.length; i += 4) {
    const r = next();
    data[i] = r & 255;
    data[i + 1] = (r >> 8) & 255;
    data[i + 2] = (r >> 16) & 255;
    data[i + 3] = 255;
  }
  return encodePng({ width: size, height: size, data }, false);
}

test.beforeAll(async () => {
  dir = await mkdtemp(join(tmpdir(), 'clientpdf-e2e4-'));
  samplePath = join(dir, 'sample.pdf');
  await writeFile(samplePath, await makeTestPdf(2));

  const doc = await PDFDocument.create();
  const page = doc.addPage([400, 400]);
  page.drawImage(await doc.embedPng(noisyPng(300)), { x: 20, y: 20, width: 300, height: 300 });
  imagePdfPath = join(dir, 'with-image.pdf');
  await writeFile(imagePdfPath, await doc.save());

  pngPath = join(dir, 'picture.png');
  await writeFile(pngPath, noisyPng(64));
});

async function open(page: Page, path: string | string[]) {
  await page.goto('/');
  await page.getByTestId('file-input').setInputFiles(path);
  await expect(page.getByText(/Page 1 of/)).toBeVisible();
}

async function pickTool(page: Page, name: string | RegExp) {
  await page.getByRole('button', { name: /Tools/ }).click();
  await page.getByRole('menuitem', { name }).click();
}

async function save(download: import('@playwright/test').Download, name: string): Promise<Buffer> {
  const out = join(dir, name);
  await download.saveAs(out);
  return readFile(out);
}

async function pageContent(bytes: Uint8Array, index = 0): Promise<string> {
  const doc = await PDFDocument.load(bytes);
  const contents = doc.getPages()[index].node.Contents();
  const streams = contents instanceof PDFArray ? contents.asArray().map((r) => doc.context.lookup(r)) : [contents];
  return streams
    .filter((s): s is PDFRawStream => s instanceof PDFRawStream)
    .map((s) => Buffer.from(decodePDFRawStream(s).decode()).toString('latin1'))
    .join('\n')
    .replace(/<([0-9A-Fa-f]+)> Tj/g, (_, hex: string) => `(${Buffer.from(hex, 'hex').toString('latin1')}) Tj`);
}

test.describe('conversion', () => {
  test('JPG/PNG to PDF: an image opens as a page and exports with the image embedded', async ({ page }) => {
    await page.goto('/');
    await page.getByRole('button', { name: /JPG\/PNG to PDF/ }).click({ trial: true });
    await page.getByTestId('image-input').setInputFiles(pngPath);
    await expect(page.getByText('Page 1 of 1')).toBeVisible();
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: /download pdf/i }).click()]);
    const doc = await PDFDocument.load(await save(download, 'from-image.pdf'));
    expect(doc.getPageCount()).toBe(1);
    expect(doc.getPages()[0].node.Resources()!.lookup(PDFName.of('XObject'))).toBeDefined();
  });

  test('several images become several pages, and a non-image is rejected clearly', async ({ page }) => {
    const bad = join(dir, 'notes.txt');
    await writeFile(bad, 'hello');
    await page.goto('/');
    await page.getByTestId('file-input').setInputFiles([pngPath, pngPath]);
    await expect(page.getByText('Page 1 of 2')).toBeVisible();
    await page.getByRole('button', { name: /close/i }).click();
    await page.getByTestId('file-input').setInputFiles(bad);
    await expect(page.getByText(/notes\.txt is not a PDF or image file/)).toBeVisible();
  });

  test('PDF to PNG: one image per page, zipped', async ({ page }) => {
    await open(page, samplePath);
    await pickTool(page, /PDF to JPG/);
    await page.getByLabel('Resolution').selectOption('72');
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: /Convert & download/ }).click()]);
    const files = unzipSync(await save(download, 'pages.zip'));
    expect(Object.keys(files).sort()).toEqual(['sample-page-1.png', 'sample-page-2.png']);
    expect([...files['sample-page-1.png'].slice(1, 4)]).toEqual([0x50, 0x4e, 0x47]);
  });

  test('PDF to PNG respects a page range and produces a single file', async ({ page }) => {
    await open(page, samplePath);
    await pickTool(page, /PDF to JPG/);
    await page.getByLabel('Page range').fill('2');
    await page.getByLabel('Format').selectOption('jpeg');
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: /Convert & download/ }).click()]);
    expect(download.suggestedFilename()).toBe('sample-page-2.jpg');
    const bytes = await save(download, 'one.jpg');
    expect([bytes[0], bytes[1]]).toEqual([0xff, 0xd8]);
  });

  test('PDF to text extracts the real text with page separators', async ({ page }) => {
    await open(page, samplePath);
    await pickTool(page, /PDF to text/);
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: /Extract & download/ }).click()]);
    expect(download.suggestedFilename()).toBe('sample.txt');
    const text = (await save(download, 'out.txt')).toString('utf8');
    expect(text).toContain('Test page 1');
    expect(text).toContain('--- Page 2 ---');
    expect(text).toContain('Test page 2');
  });

  test('PDF to Word is labelled best-effort and writes a real .docx', async ({ page }) => {
    await open(page, samplePath);
    await pickTool(page, /PDF to Word/);
    await expect(page.getByRole('note')).toContainText('Best effort — layout may not be preserved');
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: /Convert & download/ }).click()]);
    expect(download.suggestedFilename()).toBe('sample.docx');
    const files = unzipSync(await save(download, 'out.docx'));
    const xml = strFromU8(files['word/document.xml']);
    expect(xml).toContain('Test page 1');
    expect(xml).toContain('Test page 2');
  });

  test('PDF to text says so when there is no text to extract', async ({ page }) => {
    await open(page, imagePdfPath);
    await pickTool(page, /PDF to text/);
    await page.getByRole('button', { name: /Extract & download/ }).click();
    await expect(page.getByText(/No selectable text was found/)).toBeVisible();
  });
});

test.describe('optimize', () => {
  test('compress re-encodes a large image and the download is smaller', async ({ page }) => {
    await open(page, imagePdfPath);
    const original = (await readFile(imagePdfPath)).length;
    await pickTool(page, /Compress/);
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: /Compress & download/ }).click()]);
    const bytes = await save(download, 'compressed.pdf');
    expect(bytes.length).toBeLessThan(original * 0.85);
    const doc = await PDFDocument.load(bytes);
    const images = [...doc.context.enumerateIndirectObjects()].filter(([, o]) => o instanceof PDFRawStream && o.dict.get(PDFName.of('Subtype'))?.toString() === '/Image');
    expect(images).toHaveLength(1);
    expect((images[0][1] as PDFRawStream).dict.get(PDFName.of('Filter'))?.toString()).toBe('/DCTDecode');
    await expect(page.getByText(/smaller/)).toBeVisible();
  });

  test('compress says plainly when there are no images', async ({ page }) => {
    await open(page, samplePath);
    await pickTool(page, /Compress/);
    await page.getByRole('button', { name: /Compress & download/ }).click();
    await expect(page.getByText(/no embedded images/)).toBeVisible();
  });

  test('extract all images downloads each picture as a PNG', async ({ page }) => {
    await open(page, imagePdfPath);
    const [download] = await Promise.all([page.waitForEvent('download'), pickTool(page, /Extract all images/)]);
    expect(download.suggestedFilename()).toBe('with-image-page-1-image-1.png');
    const bytes = await save(download, 'extracted.png');
    const png = await PDFDocument.create().then((d) => d.embedPng(bytes));
    expect([png.width, png.height]).toEqual([300, 300]);
  });

  test('extract images reports a PDF with none', async ({ page }) => {
    await open(page, samplePath);
    await pickTool(page, /Extract all images/);
    await expect(page.getByText('This PDF contains no images.')).toBeVisible();
  });

  test('grayscale asks for confirmation, then produces a rasterized copy', async ({ page }) => {
    await open(page, samplePath);
    await pickTool(page, /Convert to grayscale/);
    await expect(page.getByRole('alertdialog')).toContainText('no longer be selectable');
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: 'Convert' }).click()]);
    const doc = await PDFDocument.load(await save(download, 'gray.pdf'));
    expect(doc.getPageCount()).toBe(2);
    const content = await pageContent(await readFile(join(dir, 'gray.pdf')));
    expect(content).not.toContain('Tj'); // no text operators: the page is an image now
  });

  test('declining the grayscale confirmation changes nothing', async ({ page }) => {
    await open(page, samplePath);
    await pickTool(page, /Convert to grayscale/);
    await page.getByRole('button', { name: 'Cancel' }).click();
    await expect(page.getByRole('alertdialog')).toHaveCount(0);
  });
});

test.describe('OCR', () => {
  test('recognizes a scanned page and embeds an invisible, searchable text layer', async ({ page }) => {
    test.setTimeout(240_000);
    await page.goto('/');
    // Render "scanned" text to a bitmap in the browser, then wrap it in an image-only PDF.
    const dataUrl = await page.evaluate(() => {
      const c = document.createElement('canvas');
      c.width = 1275;
      c.height = 1650;
      const x = c.getContext('2d')!;
      x.fillStyle = '#fff';
      x.fillRect(0, 0, c.width, c.height);
      x.fillStyle = '#000';
      x.font = 'bold 96px Arial';
      x.fillText('HELLO WORLD', 120, 300);
      x.fillText('SCANNED PAGE', 120, 520);
      x.fillText('OCR TEST', 120, 740);
      return c.toDataURL('image/png');
    });
    const doc = await PDFDocument.create();
    const p = doc.addPage([612, 792]);
    p.drawImage(await doc.embedPng(Buffer.from(dataUrl.split(',')[1], 'base64')), { x: 0, y: 0, width: 612, height: 792 });
    const scanPath = join(dir, 'scan.pdf');
    await writeFile(scanPath, await doc.save());

    await page.getByTestId('file-input').setInputFiles(scanPath);
    await expect(page.getByText('Page 1 of 1')).toBeVisible();
    await pickTool(page, /OCR/);
    const [download] = await Promise.all([page.waitForEvent('download', { timeout: 200_000 }), page.getByRole('button', { name: /Recognize text/ }).click()]);
    expect(download.suggestedFilename()).toBe('scan-ocr.pdf');
    const bytes = await save(download, 'scan-ocr.pdf');

    const content = await pageContent(bytes);
    expect(content).toContain('3 Tr');
    const words = [...content.matchAll(/\(([^)]*) \) Tj/g)].map((m) => m[1].toUpperCase());
    expect(words.some((w) => w.includes('HELLO'))).toBe(true);
    expect(words.some((w) => w.includes('WORLD'))).toBe(true);
    expect(words.some((w) => w.includes('SCANNED'))).toBe(true);
    // The image is still there — OCR only adds a layer.
    expect((await PDFDocument.load(bytes)).getPages()[0].node.Resources()!.lookup(PDFName.of('XObject'))).toBeDefined();

    // And the layer really is real text: opening the result and extracting text finds it.
    await page.getByRole('button', { name: /close/i }).click();
    await page.getByTestId('file-input').setInputFiles(join(dir, 'scan-ocr.pdf'));
    await expect(page.getByText('Page 1 of 1')).toBeVisible();
    await pickTool(page, /PDF to text/);
    const [txt] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: /Extract & download/ }).click()]);
    const text = (await save(txt, 'ocr.txt')).toString('utf8').toUpperCase();
    expect(text).toContain('HELLO');
    expect(text).toContain('WORLD');
  });

  test('skips pages that already have text, and says so', async ({ page }) => {
    test.setTimeout(120_000);
    const { StandardFonts } = await import('pdf-lib');
    const doc = await PDFDocument.create();
    const font = await doc.embedFont(StandardFonts.Helvetica);
    doc.addPage([400, 600]).drawText('This page already contains plenty of real selectable text.', { x: 20, y: 500, size: 11, font });
    const textPath = join(dir, 'texty.pdf');
    await writeFile(textPath, await doc.save());
    await open(page, textPath);
    await pickTool(page, /OCR/);
    await page.getByRole('button', { name: /Recognize text/ }).click();
    await expect(page.getByText(/every selected page already contains text/)).toBeVisible({ timeout: 100_000 });
  });
});

test.describe('compare', () => {
  test('finds the text and pixel differences between two PDFs', async ({ page }) => {
    const changed = await PDFDocument.load(await makeTestPdf(2));
    const { StandardFonts, rgb } = await import('pdf-lib');
    const font = await changed.embedFont(StandardFonts.Helvetica);
    const second = changed.getPages()[1];
    second.drawRectangle({ x: 0, y: 500, width: 400, height: 80, color: rgb(1, 1, 1) }); // wipe the original heading
    second.drawText('Changed heading here', { x: 40, y: 550, size: 24, font });
    const otherPath = join(dir, 'other.pdf');
    await writeFile(otherPath, await changed.save());

    await open(page, samplePath);
    await pickTool(page, /Compare with another PDF/);
    await page.getByTestId('compare-file-input').setInputFiles(otherPath);

    await expect(page.getByTestId('compare-summary')).toContainText('1 of 2 pages have text differences');
    // It jumps to the first changed page (2); the diff marks removed and added words.
    await expect(page.getByTestId('text-diff').locator('del')).not.toHaveCount(0);
    await expect(page.getByTestId('text-diff').locator('ins')).toContainText('Changed');

    await page.getByRole('button', { name: 'Visual differences' }).click();
    await expect(page.getByTestId('visual-summary')).toContainText('% of pixels differ');
    await page.getByRole('button', { name: 'Previous page' }).click();
    await expect(page.getByTestId('visual-summary')).toContainText('identical');
  });

  test('reports identical documents', async ({ page }) => {
    await open(page, samplePath);
    await pickTool(page, /Compare with another PDF/);
    await page.getByTestId('compare-file-input').setInputFiles(samplePath);
    await expect(page.getByTestId('compare-summary')).toContainText('No text differences found');
  });
});

test.describe('batch', () => {
  test('applies one operation to several files with per-file progress, and lists failures', async ({ page }) => {
    const broken = join(dir, 'broken.pdf');
    await writeFile(broken, 'this is not really a pdf');
    await page.goto('/');
    await page.getByRole('button', { name: /Batch process/ }).click();
    await page.getByTestId('batch-file-input').setInputFiles([samplePath, imagePdfPath, broken]);
    await expect(page.getByTestId('batch-file-list')).toContainText('sample.pdf');

    // Nothing selected yet: the Process button is disabled.
    await expect(page.getByRole('button', { name: /Process 3 files/ })).toBeDisabled();
    await page.getByLabel('Rotate all pages').selectOption('90');
    await page.getByRole('button', { name: /Process 3 files/ }).click();

    await expect(page.getByTestId('batch-summary')).toContainText('2 of 3 files processed, 1 failed');
    await expect(page.getByTestId('batch-progress')).toContainText('broken.pdf');
    await expect(page.locator('[data-status="failed"]')).toHaveCount(1);
    await expect(page.locator('[data-status="done"]')).toHaveCount(2);

    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: /Download 2 files/ }).click()]);
    const files = unzipSync(await save(download, 'batch.zip'));
    expect(Object.keys(files).sort()).toEqual(['sample-processed.pdf', 'with-image-processed.pdf']);
    const out = await PDFDocument.load(files['sample-processed.pdf']);
    expect(out.getPageCount()).toBe(2);
    expect(out.getPages().map((p) => p.getRotation().angle)).toEqual([90, 90]);
  });

  test('batch design: applies a watermark configured through the design dialog, and presets round-trip', async ({ page }) => {
    await page.goto('/');
    await page.getByRole('button', { name: /Batch process/ }).click();
    await page.getByTestId('batch-file-input').setInputFiles([samplePath]);
    await page.getByRole('button', { name: /Watermark, page numbers/ }).click();
    await page.getByRole('checkbox', { name: 'Watermark' }).check();
    await page.getByLabel('Text', { exact: true }).fill('BATCH WM');
    await page.getByLabel('Preset name').fill('My mark');
    await page.getByRole('button', { name: 'Save preset' }).click();
    await expect(page.getByText('Saved "My mark".')).toBeVisible();
    await page.getByRole('button', { name: 'Use these settings' }).click();
    await page.getByRole('button', { name: /Process 1 file/ }).click();
    await expect(page.getByTestId('batch-summary')).toContainText('1 of 1 file processed');
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: /Download result/ }).click()]);
    const content = await pageContent(await save(download, 'wm.pdf'));
    expect(content.toLowerCase()).toContain('batch wm');

    // The saved preset is available next time the design dialog opens.
    await page.reload();
    await open(page, samplePath);
    await page.getByRole('button', { name: 'Design…' }).click();
    await page.getByLabel('Saved presets').selectOption('My mark');
    await expect(page.getByLabel('Text', { exact: true })).toHaveValue('BATCH WM');
  });
});

test.describe('repair', () => {
  test('rebuilds a PDF whose startxref pointer is wrong, then opens it', async ({ page }) => {
    // Classic (non-stream) xref so the damage is the realistic kind qpdf can recover from: a bad startxref offset.
    const doc = await PDFDocument.create();
    doc.addPage([400, 600]);
    doc.addPage([400, 600]);
    const good = Buffer.from(await doc.save({ useObjectStreams: false })).toString('latin1');
    const damagedPath = join(dir, 'damaged.pdf');
    await writeFile(damagedPath, Buffer.from(good.replace(/startxref\s+\d+/, 'startxref\n7'), 'latin1'));

    await page.goto('/');
    await page.getByRole('button', { name: /Repair PDF/ }).click({ trial: true });
    await page.getByTestId('repair-input').setInputFiles(damagedPath);
    await expect(page.getByText(/Page 1 of 2/)).toBeVisible({ timeout: 30_000 });
  });

  test('offers to repair a file that cannot be opened, then opens it', async ({ page }) => {
    const doc = await PDFDocument.create();
    doc.addPage([400, 600]);
    doc.addPage([400, 600]);
    const good = Buffer.from(await doc.save({ useObjectStreams: false })).toString('latin1');
    // The catalog's link to the page tree is gone: pdf-lib can't list the pages, so opening fails as "damaged".
    const cutPath = join(dir, 'no-page-tree.pdf');
    await writeFile(cutPath, Buffer.from(good.replace('/Pages ', '/Pagex '), 'latin1'));

    await page.goto('/');
    await page.getByTestId('file-input').setInputFiles(cutPath);
    await expect(page.getByRole('alertdialog')).toContainText('looks damaged');
    await page.getByRole('button', { name: 'Try to repair' }).click();
    await expect(page.getByText('Page 1 of 2')).toBeVisible({ timeout: 30_000 });
  });

  test('declining the repair offer leaves the file unopened', async ({ page }) => {
    const junk = join(dir, 'junk2.pdf');
    await writeFile(junk, '%PDF-1.4\n1 0 obj << /Type /Nothing >> endobj');
    await page.goto('/');
    await page.getByTestId('file-input').setInputFiles(junk);
    await page.getByRole('alertdialog').getByRole('button', { name: 'Cancel' }).click();
    await expect(page.getByRole('heading', { name: 'ClientPDF' })).toBeVisible();
  });

  test('says so when a file is beyond repair', async ({ page }) => {
    const junk = join(dir, 'junk.pdf');
    await writeFile(junk, '%PDF-1.4\nnothing useful here at all');
    await page.goto('/');
    await page.getByTestId('repair-input').setInputFiles(junk);
    await expect(page.getByText(/Too much of this file is damaged/)).toBeVisible({ timeout: 30_000 });
  });
});

test.describe('form designer', () => {
  async function dragOnPage(page: Page, from: [number, number], to: [number, number]) {
    const box = (await page.getByTestId('field-designer').boundingBox())!;
    await page.mouse.move(box.x + box.width * from[0], box.y + box.height * from[1]);
    await page.mouse.down();
    await page.mouse.move(box.x + box.width * to[0], box.y + box.height * to[1], { steps: 5 });
    await page.mouse.up();
  }

  test('places, edits and exports real fillable fields', async ({ page }) => {
    await open(page, samplePath);
    await pickTool(page, /Create form fields/);
    await expect(page.getByTestId('form-designer-toolbar')).toBeVisible();

    await page.getByRole('button', { name: 'Text field' }).click();
    await dragOnPage(page, [0.1, 0.3], [0.7, 0.34]);
    await expect(page.getByTestId('designed-field')).toHaveCount(1);
    await expect(page.getByTestId('designed-field')).toHaveAttribute('data-field-name', 'Text1');

    // Rename through the properties panel; an invalid/duplicate name is refused with a reason.
    await page.getByLabel('Field name').fill('email');
    await page.getByLabel('Field name').blur();
    await expect(page.getByTestId('designed-field')).toHaveAttribute('data-field-name', 'email');

    await page.getByRole('button', { name: 'Checkbox' }).click();
    await dragOnPage(page, [0.1, 0.5], [0.15, 0.53]);
    await page.getByRole('button', { name: 'Radio button' }).click();
    await dragOnPage(page, [0.1, 0.6], [0.14, 0.63]);
    await page.getByRole('button', { name: 'Radio button' }).click();
    await dragOnPage(page, [0.3, 0.6], [0.34, 0.63]);
    await page.getByRole('button', { name: 'Dropdown' }).click();
    await dragOnPage(page, [0.1, 0.7], [0.5, 0.74]);
    await expect(page.getByTestId('designed-field')).toHaveCount(5);

    await page.getByRole('button', { name: 'Done' }).click();
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: /download pdf/i }).click()]);
    const out = await PDFDocument.load(await save(download, 'designed.pdf'));
    const form = out.getForm();
    expect(form.getFields().map((f) => f.getName()).sort()).toEqual(['Checkbox1', 'Dropdown1', 'Group1', 'email']);
    expect(form.getRadioGroup('Group1').acroField.getWidgets()).toHaveLength(2);
    expect(form.getDropdown('Dropdown1').getOptions()).toEqual(['Option 1', 'Option 2']);
    // Only the page the fields were drawn on has widgets.
    expect(out.getPages()[0].node.Annots()!.size()).toBe(5);
    expect(out.getPages()[1].node.Annots()?.size() ?? 0).toBe(0);
  });

  test('refuses a duplicate field name, supports undo, and Delete removes the selected field', async ({ page }) => {
    await open(page, samplePath);
    await pickTool(page, /Create form fields/);
    await page.getByRole('button', { name: 'Text field' }).click();
    await dragOnPage(page, [0.1, 0.3], [0.5, 0.34]);
    await page.getByRole('button', { name: 'Text field' }).click();
    await dragOnPage(page, [0.1, 0.5], [0.5, 0.54]);
    await expect(page.getByTestId('designed-field')).toHaveCount(2);

    await page.getByLabel('Field name').fill('Text1'); // the other field's name
    await page.getByLabel('Field name').blur();
    await expect(page.getByRole('alert')).toContainText('already used by another field');
    await expect(page.getByTestId('designed-field').last()).toHaveAttribute('data-field-name', 'Text2');

    // Undo removes the second placement, redo restores it.
    await page.getByRole('button', { name: /undo/i }).click();
    await expect(page.getByTestId('designed-field')).toHaveCount(1);
    await page.getByRole('button', { name: /redo/i }).click();
    await expect(page.getByTestId('designed-field')).toHaveCount(2);

    await page.getByTestId('designed-field').first().click();
    await page.keyboard.press('Delete');
    await expect(page.getByTestId('designed-field')).toHaveCount(1);
  });

  test('dragging a placed field moves it, and the exported widget follows', async ({ page }) => {
    await open(page, samplePath);
    await pickTool(page, /Create form fields/);
    await page.getByRole('button', { name: 'Text field' }).click();
    await dragOnPage(page, [0.1, 0.2], [0.5, 0.25]);
    const field = page.getByTestId('designed-field');
    const before = (await field.boundingBox())!;
    await page.mouse.move(before.x + before.width / 2, before.y + before.height / 2);
    await page.mouse.down();
    await page.mouse.move(before.x + before.width / 2, before.y + before.height / 2 + 100, { steps: 5 });
    await page.mouse.up();
    const after = (await field.boundingBox())!;
    expect(after.y - before.y).toBeGreaterThan(80);
    expect(Math.abs(after.x - before.x)).toBeLessThan(3);

    await page.getByRole('button', { name: 'Done' }).click();
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: /download pdf/i }).click()]);
    const out = await PDFDocument.load(await save(download, 'moved.pdf'));
    const rect = out.getForm().getTextField('Text1').acroField.getWidgets()[0].getRectangle();
    // Moved down the page => lower y in PDF space than where it started (0.2 from the top of a 600pt page = y ~ 480).
    expect(rect.y).toBeLessThan(440);
  });
});

test.describe('add image', () => {
  test('the Image annotation tool places a PNG that is baked into the exported page', async ({ page }) => {
    await open(page, samplePath);
    await page.getByRole('button', { name: /Annotate/ }).click();
    await page.getByRole('button', { name: 'Image', exact: true }).click();
    await page.getByTestId('annotate-image-input').setInputFiles(pngPath);
    await expect(page.getByText('Add image')).toHaveCount(0); // (no stray label); the real check is the export below
    await page.getByRole('button', { name: 'Done' }).click();
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: /download pdf/i }).click()]);
    const out = await PDFDocument.load(await save(download, 'with-image-annot.pdf'));
    const xobjects = out.getPages()[0].node.Resources()!.lookup(PDFName.of('XObject'));
    expect(xobjects).toBeDefined();
  });

  test('rejects a non-image file with a message', async ({ page }) => {
    await open(page, samplePath);
    await page.getByRole('button', { name: /Annotate/ }).click();
    await page.getByRole('button', { name: 'Image', exact: true }).click();
    await page.getByTestId('annotate-image-input').setInputFiles(join(dir, 'sample.pdf'));
    await expect(page.getByText(/isn't a PNG or JPG image/)).toBeVisible();
  });
});

test.describe('landing page launches tools', () => {
  test('a tool card opens the file picker, then the tool dialog once a file is open', async ({ page }) => {
    await page.goto('/');
    // The disabled "coming soon" cards are gone: every card is live.
    await expect(page.locator('button:disabled', { hasText: /Coming/ })).toHaveCount(0);
    await page.getByRole('button', { name: /Compress PDF/ }).click();
    await page.getByTestId('file-input').setInputFiles(imagePdfPath);
    await expect(page.getByRole('dialog', { name: 'Compress PDF' })).toBeVisible();
  });
});
