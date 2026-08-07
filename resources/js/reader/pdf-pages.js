// resources/js/reader/pdf-pages.js
import * as pdfjsLib from 'pdfjs-dist';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';
pdfjsLib.GlobalWorkerOptions.workerSrc = workerUrl;

export async function openPdf(url) {
  const doc = await pdfjsLib.getDocument({ url }).promise;
  const cache = new Map();
  const MAX_CACHE = 6;
  async function renderPage(pageNumber, targetWidth = 900) {
    if (cache.has(pageNumber)) return cache.get(pageNumber);
    const page = await doc.getPage(pageNumber);
    const viewport = page.getViewport({ scale: 1 });
    const scaled = page.getViewport({ scale: targetWidth / viewport.width });
    const canvas = document.createElement('canvas');
    canvas.width = Math.ceil(scaled.width);
    canvas.height = Math.ceil(scaled.height);
    await page.render({ canvasContext: canvas.getContext('2d'), viewport: scaled }).promise;
    const dataUrl = canvas.toDataURL('image/jpeg', 0.85);
    cache.set(pageNumber, dataUrl);
    if (cache.size > MAX_CACHE) cache.delete(cache.keys().next().value);
    return dataUrl;
  }
  return { pageCount: doc.numPages, renderPage };
}
