# Deploying ClientPDF

ClientPDF builds to plain static files. There is no server component: no PHP, no database, no API. Upload the build output to any static host, CDN or shared hosting.

## 1. Build

```sh
npm install
npm run build
```

This runs the type-check, `vite build`, and writes `dist/precache.json` (the file list the offline service worker caches). The result is the `dist/` folder, about 40 MB, of which about 19 MB is the OCR engine and language data and 2 MB is the qpdf WASM used for passwords.

Asset paths are relative (`base: './'`), so `dist/` works from the domain root **or** any sub-folder (`https://example.com/pdf/`).

## 2. Upload (FTP / cPanel)

1. Connect with your FTP client (or open cPanel → File Manager) and go to the web root, e.g. `public_html/` (or a sub-folder such as `public_html/pdf/`).
2. Upload the **contents** of `dist/` (not the `dist` folder itself), keeping the folder structure: `index.html`, `assets/`, `pdfjs/`, `qpdf/`, `tesseract/`, `icons/`, `manifest.webmanifest`, `sw.js`, `precache.json`.
3. Open the URL. That's it.

Tips for shared hosting:

- Upload in **binary** mode (FTP clients usually auto-detect; `.wasm`, `.gz`, `.png` must not be text-converted).
- If the host serves `.wasm` / `.mjs` with a wrong MIME type, add to `.htaccess` (Apache):
  ```apache
  AddType application/wasm .wasm
  AddType text/javascript .mjs
  AddType application/manifest+json .webmanifest
  ```
- **Do not** let the host gzip-decode `*.traineddata.gz` — they must be served as the raw `.gz` bytes (the default for static files). If OCR fails to start on your host, this is the first thing to check.
- Keep `sw.js` and `precache.json` uncached or short-cached (`Cache-Control: no-cache`) so new releases are picked up. The hashed files under `assets/` can be cached forever.

## 3. HTTPS and offline mode

The offline/PWA features (service worker, install prompt) need **HTTPS** (or `localhost`). Over plain `http://` the app still works, just without offline support. The service worker caches only the app itself; user documents never pass through it.

First-use notes for offline: the app shell works offline after one visit. The OCR engine and language data (and the CJK character maps for odd PDFs) are cached the first time they're used, so run OCR once while online before relying on it offline.

## 4. Verify it is really static and private

- `npm run preview` serves `dist/` locally; with the browser's network tab open, process a file: the only requests are for the app's own files.
- Nothing in the code calls an external host: OCR uses the bundled `tesseract/` files (not a CDN), and PDF engines are bundled.

## 5. Updating

Re-run `npm run build` and re-upload. The service worker detects the new `precache.json`, installs the new version, and removes the old cache.
