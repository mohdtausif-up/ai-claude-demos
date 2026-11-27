// Copies pdf.js runtime assets (CMaps, standard fonts, image decoders, ICC
// profiles) into public/pdfjs so they are served by the static build and work
// offline. Runs automatically before `dev` and `build`.
import { cpSync, existsSync, mkdirSync, readdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const pdfjsDir = dirname(createRequire(import.meta.url).resolve('pdfjs-dist/package.json'));
const outDir = join(root, 'public', 'pdfjs');

mkdirSync(outDir, { recursive: true });
for (const dir of ['cmaps', 'standard_fonts', 'wasm', 'iccs']) {
  const from = join(pdfjsDir, dir);
  if (existsSync(from)) cpSync(from, join(outDir, dir), { recursive: true });
}
console.log('pdf.js assets copied to public/pdfjs');

// Tesseract.js runtime (worker script, WASM cores) and language packs, so OCR
// runs from this static build with no CDN fetch (nothing leaves the browser,
// and it works offline). Only the LSTM-only cores are copied — that's what
// createWorker() loads by default. Language data is the small "best_int" set.
const require = createRequire(import.meta.url);
const tessDir = dirname(require.resolve('tesseract.js/package.json'));
const coreDir = dirname(require.resolve('tesseract.js-core/package.json'));
const tessOut = join(root, 'public', 'tesseract');
mkdirSync(join(tessOut, 'core'), { recursive: true });
mkdirSync(join(tessOut, 'lang'), { recursive: true });
cpSync(join(tessDir, 'dist', 'worker.min.js'), join(tessOut, 'worker.min.js'));
for (const file of readdirSync(coreDir)) {
  if (/^tesseract-core.*-lstm\.wasm\.js$/.test(file)) cpSync(join(coreDir, file), join(tessOut, 'core', file));
}
for (const lang of ['eng', 'deu', 'fra', 'spa']) {
  const pkg = dirname(require.resolve(`@tesseract.js-data/${lang}/package.json`));
  cpSync(join(pkg, '4.0.0_best_int', `${lang}.traineddata.gz`), join(tessOut, 'lang', `${lang}.traineddata.gz`));
}
console.log('Tesseract assets copied to public/tesseract');
