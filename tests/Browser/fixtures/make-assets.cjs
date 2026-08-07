// tests/Browser/fixtures/make-assets.cjs
//
// One-shot generator for the self-contained book-reader smoke fixtures.
// Produces, under tests/Browser/fixtures/assets/:
//   - page-1.png, page-2.png  — two tiny solid-colour PNGs (the "images" reader source)
//   - sample.pdf              — a hand-written, valid, 3-page PDF (the "pdf" reader source)
//
// These outputs are committed; you only re-run this if you want to regenerate them.
// No external deps — PNG via a minimal zlib-stored encoder, PDF hand-written.
const fs = require('fs');
const path = require('path');
const zlib = require('zlib');

const OUT = path.join(__dirname, 'assets');
fs.mkdirSync(OUT, { recursive: true });

// --- Minimal PNG encoder (solid RGB, no filtering, zlib-deflated) ---
function crc32(buf) {
  let c = ~0;
  for (let i = 0; i < buf.length; i++) {
    c ^= buf[i];
    for (let k = 0; k < 8; k++) c = (c >>> 1) ^ (0xedb88320 & -(c & 1));
  }
  return (~c) >>> 0;
}
function chunk(type, data) {
  const len = Buffer.alloc(4);
  len.writeUInt32BE(data.length, 0);
  const typeBuf = Buffer.from(type, 'ascii');
  const crc = Buffer.alloc(4);
  crc.writeUInt32BE(crc32(Buffer.concat([typeBuf, data])), 0);
  return Buffer.concat([len, typeBuf, data, crc]);
}
function solidPng(w, h, [r, g, b]) {
  const sig = Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]);
  const ihdr = Buffer.alloc(13);
  ihdr.writeUInt32BE(w, 0);
  ihdr.writeUInt32BE(h, 4);
  ihdr[8] = 8; // bit depth
  ihdr[9] = 2; // colour type 2 = truecolour RGB
  // 10,11,12 = compression/filter/interlace = 0
  const row = Buffer.alloc(1 + w * 3);
  for (let x = 0; x < w; x++) {
    row[1 + x * 3] = r;
    row[1 + x * 3 + 1] = g;
    row[1 + x * 3 + 2] = b;
  }
  const raw = Buffer.concat(Array.from({ length: h }, () => row));
  const idat = zlib.deflateSync(raw);
  return Buffer.concat([
    sig,
    chunk('IHDR', ihdr),
    chunk('IDAT', idat),
    chunk('IEND', Buffer.alloc(0)),
  ]);
}

fs.writeFileSync(path.join(OUT, 'page-1.png'), solidPng(120, 160, [30, 90, 200])); // blue
fs.writeFileSync(path.join(OUT, 'page-2.png'), solidPng(120, 160, [200, 60, 40])); // red

// --- Minimal valid multi-page PDF (3 pages, each with a big page number) ---
function buildPdf(pageCount) {
  const objects = [];
  // 1: Catalog, 2: Pages, 3: Font. Pages + content follow.
  const pageObjStart = 4;
  const kids = [];
  for (let i = 0; i < pageCount; i++) {
    kids.push(`${pageObjStart + i * 2} 0 R`);
  }
  objects[1] = `<< /Type /Catalog /Pages 2 0 R >>`;
  objects[2] = `<< /Type /Pages /Kids [${kids.join(' ')}] /Count ${pageCount} >>`;
  objects[3] = `<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>`;
  for (let i = 0; i < pageCount; i++) {
    const pageObj = pageObjStart + i * 2;
    const contentObj = pageObj + 1;
    const stream = `BT /F1 96 Tf 60 350 Td (Page ${i + 1}) Tj ET`;
    objects[pageObj] =
      `<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 420] ` +
      `/Resources << /Font << /F1 3 0 R >> >> /Contents ${contentObj} 0 R >>`;
    objects[contentObj] =
      `<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`;
  }

  let pdf = '%PDF-1.4\n';
  const offsets = [];
  for (let i = 1; i < objects.length; i++) {
    offsets[i] = Buffer.byteLength(pdf, 'latin1');
    pdf += `${i} 0 obj\n${objects[i]}\nendobj\n`;
  }
  const xrefPos = Buffer.byteLength(pdf, 'latin1');
  pdf += `xref\n0 ${objects.length}\n`;
  pdf += `0000000000 65535 f \n`;
  for (let i = 1; i < objects.length; i++) {
    pdf += `${String(offsets[i]).padStart(10, '0')} 00000 n \n`;
  }
  pdf += `trailer\n<< /Size ${objects.length} /Root 1 0 R >>\n`;
  pdf += `startxref\n${xrefPos}\n%%EOF`;
  return Buffer.from(pdf, 'latin1');
}

fs.writeFileSync(path.join(OUT, 'sample.pdf'), buildPdf(3));

console.log('Wrote fixtures:');
for (const f of ['page-1.png', 'page-2.png', 'sample.pdf']) {
  const st = fs.statSync(path.join(OUT, f));
  console.log(`  assets/${f}  (${st.size} bytes)`);
}
