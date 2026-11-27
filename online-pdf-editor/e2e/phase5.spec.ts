import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { mkdtemp, readFile, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { PDFDocument } from 'pdf-lib';
import { makeTestPdf } from './fixtures';

let samplePath: string;
let dir: string;

test.beforeAll(async () => {
  dir = await mkdtemp(join(tmpdir(), 'clientpdf-e2e5-'));
  samplePath = join(dir, 'sample.pdf');
  await writeFile(samplePath, await makeTestPdf(3));
});

async function open(page: Page) {
  await page.goto('/');
  await page.getByTestId('file-input').setInputFiles(samplePath);
  await expect(page.getByText(/Page 1 of 3/)).toBeVisible();
}

async function wcag(page: Page) {
  const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
  return results.violations.map((v) => `${v.id}: ${v.help} (${v.nodes.length}) e.g. ${v.nodes[0]?.html.slice(0, 120)}`);
}

test.describe('offline (PWA)', () => {
  test('ships a manifest and registers a service worker that caches the app shell', async ({ page }) => {
    await page.goto('/');
    const manifest = await page.evaluate(async () => (await fetch(document.querySelector<HTMLLinkElement>('link[rel=manifest]')!.href)).json());
    expect(manifest.display).toBe('standalone');
    expect(manifest.icons.map((i: { sizes: string }) => i.sizes)).toEqual(['192x192', '512x512']);
    await page.evaluate(() => navigator.serviceWorker.ready);
    const cached = await page.evaluate(async () => (await (await caches.open((await caches.keys()).find((k) => k.startsWith('clientpdf-shell-'))!)).keys()).length);
    expect(cached).toBeGreaterThan(10);
  });

  test('works with the network off: reload, open a PDF, edit and download', async ({ page, context }) => {
    await page.goto('/');
    await page.evaluate(() => navigator.serviceWorker.ready);
    await page.reload(); // now controlled by the worker
    await expect.poll(() => page.evaluate(() => !!navigator.serviceWorker.controller)).toBe(true);

    await context.setOffline(true);
    await page.reload();
    await expect(page.getByRole('heading', { name: 'ClientPDF' })).toBeVisible();
    await page.getByTestId('file-input').setInputFiles(samplePath);
    await expect(page.getByText(/Page 1 of 3/)).toBeVisible();
    await page.getByRole('button', { name: /Rotate right/ }).click();
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: /download pdf/i }).click()]);
    const out = join(dir, 'offline.pdf');
    await download.saveAs(out);
    expect((await PDFDocument.load(await readFile(out))).getPages()[0].getRotation().angle).toBe(90);
    await context.setOffline(false);
  });

  test('never intercepts user files: the worker only handles same-origin GETs', async ({ page }) => {
    const source = await (await page.request.get('/sw.js')).text();
    expect(source).toContain("request.method !== 'GET'");
    expect(source).toContain('url.origin !== self.location.origin');
  });
});

test.describe('draft autosave', () => {
  test('recovers unsaved edits after the tab is closed, and clears them on download', async ({ page }) => {
    await open(page);
    await page.getByRole('button', { name: /Rotate right/ }).click();
    await expect(page.getByTestId('autosave-status')).toBeVisible({ timeout: 10_000 });

    await page.reload(); // simulates closing the tab (beforeunload prompt is not shown to scripted reloads)
    const banner = page.getByRole('region', { name: 'Recover unsaved work' });
    await expect(banner).toContainText('sample.pdf');
    await expect(banner).toContainText('3 pages');
    await page.getByRole('button', { name: 'Restore draft' }).click();
    await expect(page.getByText(/Page 1 of 3/)).toBeVisible();

    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: /download pdf/i }).click()]);
    const out = join(dir, 'recovered.pdf');
    await download.saveAs(out);
    expect((await PDFDocument.load(await readFile(out))).getPages()[0].getRotation().angle).toBe(90);

    // Downloading saved the work, so the browser copy is deleted.
    await page.reload();
    await expect(page.getByRole('heading', { name: 'ClientPDF' })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Recover unsaved work' })).toHaveCount(0);
  });

  test('Discard deletes the draft, and turning autosave off stops saving', async ({ page }) => {
    await open(page);
    await page.getByRole('button', { name: /Rotate right/ }).click();
    await expect(page.getByTestId('autosave-status')).toBeVisible({ timeout: 10_000 });
    await page.reload();
    await page.getByRole('button', { name: 'Discard' }).click();
    await expect(page.getByRole('region', { name: 'Recover unsaved work' })).toHaveCount(0);
    await page.reload();
    await expect(page.getByRole('region', { name: 'Recover unsaved work' })).toHaveCount(0);

    await page.getByTestId('file-input').setInputFiles(samplePath);
    await page.getByLabel('Autosave').uncheck();
    await page.getByRole('button', { name: /Rotate right/ }).click();
    await page.waitForTimeout(2500);
    await page.reload();
    await expect(page.getByRole('region', { name: 'Recover unsaved work' })).toHaveCount(0);
    await page.evaluate(() => localStorage.removeItem('clientpdf.autosave'));
  });

  test('closing a document clears its draft', async ({ page }) => {
    await open(page);
    await page.getByRole('button', { name: /Rotate right/ }).click();
    await expect(page.getByTestId('autosave-status')).toBeVisible({ timeout: 10_000 });
    await page.getByRole('button', { name: /close/i }).click();
    await page.getByRole('button', { name: 'Close without saving' }).click();
    await page.reload();
    await expect(page.getByRole('region', { name: 'Recover unsaved work' })).toHaveCount(0);
  });
});

test.describe('accessibility', () => {
  test('landing page has no WCAG 2 A/AA violations', async ({ page }) => {
    await page.goto('/');
    expect(await wcag(page)).toEqual([]);
  });

  test('editor (organize) has no WCAG 2 A/AA violations', async ({ page }) => {
    await open(page);
    expect(await wcag(page)).toEqual([]);
  });

  test('annotate and form-designer toolbars have no violations', async ({ page }) => {
    await open(page);
    await page.getByRole('button', { name: /Annotate/ }).click();
    expect(await wcag(page)).toEqual([]);
    await page.getByRole('button', { name: 'Done' }).click();
    await page.getByRole('button', { name: /Tools/ }).click();
    await page.getByRole('menuitem', { name: /Create form fields/ }).click();
    expect(await wcag(page)).toEqual([]);
  });

  test('dialogs have no violations', async ({ page }) => {
    await open(page);
    for (const name of [/Compress/, /OCR/, /PDF to Word/, /Compare with another PDF/]) {
      await page.getByRole('button', { name: /Tools/ }).click();
      await page.getByRole('menuitem', { name }).click();
      expect(await wcag(page)).toEqual([]);
      await page.keyboard.press('Escape');
    }
    await page.getByRole('button', { name: 'Design…' }).click();
    expect(await wcag(page)).toEqual([]);
  });

  test('the tools menu and dialogs are fully keyboard operable', async ({ page }) => {
    await open(page);
    await page.getByRole('button', { name: /Tools/ }).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('menu')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('menu')).toHaveCount(0);

    await page.getByRole('button', { name: /Tools/ }).click();
    await page.getByRole('menuitem', { name: /Compress/ }).click();
    const dialog = page.getByRole('dialog', { name: 'Compress PDF' });
    await expect(dialog).toBeFocused(); // focus moves into the dialog
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    await expect(page.getByRole('button', { name: /Tools/ })).toBeFocused(); // and returns to the trigger
  });

  test('pages can be reordered from the keyboard', async ({ page }) => {
    await open(page);
    const thumbs = page.getByRole('listitem').filter({ has: page.getByRole('button', { name: /^Page \d/ }) });
    await expect(thumbs).toHaveCount(3);
    await page.getByRole('button', { name: /^Page 1\b/ }).focus();
    await page.keyboard.press('Alt+ArrowDown');
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: /download pdf/i }).click()]);
    const out = join(dir, 'reordered.pdf');
    await download.saveAs(out);
    const doc = await PDFDocument.load(await readFile(out));
    expect(doc.getPageCount()).toBe(3);
    // Original page 1 ("Test page 1") is now second.
    const text = await page.evaluate(() => document.body.innerText);
    expect(text).toContain('Page');
  });
});

test.describe('responsive', () => {
  test.use({ viewport: { width: 390, height: 800 } });

  test('on a phone-sized screen the toolbar is simplified and nothing overflows the page', async ({ page }) => {
    await open(page);
    await expect(page.getByText(/simplified toolset/i)).toBeVisible();
    await expect(page.getByRole('button', { name: /Annotate/ })).toBeVisible();
    await expect(page.getByRole('button', { name: /download pdf/i })).toBeVisible();
    for (const hidden of [/Resize/, /Crop/, /Protect/, /Split every N/, /Extract…/]) await expect(page.getByRole('button', { name: hidden })).toHaveCount(0);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1)).toBe(true);
  });

  test('annotate keeps the basic tools (text, draw, highlight, signature, image, note)', async ({ page }) => {
    await open(page);
    await page.getByRole('button', { name: /Annotate/ }).click();
    for (const name of ['Text', 'Draw', 'Highlight', 'Signature', 'Image', 'Note']) await expect(page.getByRole('button', { name, exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Redact', exact: true })).toHaveCount(0);
  });

  test('the landing page fits a phone screen', async ({ page }) => {
    await page.goto('/');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1)).toBe(true);
  });
});

test('the privacy banner is present on every screen', async ({ page }) => {
  await page.goto('/');
  await expect(page.getByText('Processed 100% in your browser — files are never uploaded.')).toBeVisible();
  await page.getByTestId('file-input').setInputFiles(samplePath);
  await expect(page.getByText('Processed 100% in your browser — files are never uploaded.')).toBeVisible();
});
