/** Shared pdf.js bootstrap — worker URL and app-asset paths, used by every pdf.js call site. */
import * as pdfjs from 'pdfjs-dist';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;

/**
 * CMaps, standard fonts and decoders are copied to public/pdfjs by
 * scripts/copy-pdfjs-assets.mjs. They're app assets, not user data. The URL
 * must be absolute: pdf.js fetches them from inside its worker.
 */
export function pdfjsAssetUrl(dir: string): string {
  return new URL(`pdfjs/${dir}/`, document.baseURI).href;
}

export { pdfjs };

/** Opens raw PDF bytes in pdf.js with this app's asset paths. The caller must destroy() the returned task. */
export function openPdfBytes(bytes: Uint8Array): pdfjs.PDFDocumentLoadingTask {
  return pdfjs.getDocument({
    // pdf.js takes ownership of (detaches) the buffer it's given, so pass a copy.
    data: bytes.slice(),
    cMapUrl: pdfjsAssetUrl('cmaps'),
    cMapPacked: true,
    standardFontDataUrl: pdfjsAssetUrl('standard_fonts'),
    wasmUrl: pdfjsAssetUrl('wasm'),
    iccUrl: pdfjsAssetUrl('iccs'),
  });
}
