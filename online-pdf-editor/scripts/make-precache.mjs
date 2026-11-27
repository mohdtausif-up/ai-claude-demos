// Writes dist/precache.json: the list of app-shell files the service worker caches at install.
// Large optional assets (OCR engine/languages, CMaps) are left to be cached on first use.
import { createHash } from 'node:crypto';
import { readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { join, relative, sep } from 'node:path';

const dist = 'dist';
const SKIP = [/\.map$/, /^precache\.json$/, /^sw\.js$/, /^pdfjs\/cmaps\//, /^tesseract\//];
const files = [];

(function walk(dir) {
  for (const name of readdirSync(dir)) {
    const full = join(dir, name);
    if (statSync(full).isDirectory()) walk(full);
    else {
      const rel = relative(dist, full).split(sep).join('/');
      if (!SKIP.some((re) => re.test(rel))) files.push(rel);
    }
  }
})(dist);

files.sort();
const hash = createHash('sha256');
for (const f of files) hash.update(f).update(readFileSync(join(dist, f)));
writeFileSync(join(dist, 'precache.json'), JSON.stringify({ version: hash.digest('hex').slice(0, 12), files: ['./', ...files] }, null, 1));
console.log(`precache.json: ${files.length} files`);
