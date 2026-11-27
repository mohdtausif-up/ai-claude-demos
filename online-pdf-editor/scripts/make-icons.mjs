// Generates the PWA icons (public/icons/icon-192.png, icon-512.png). Run once; output is committed.
import { mkdirSync, writeFileSync } from 'node:fs';
import { zlibSync } from 'fflate';

function crc32(buf) {
  let crc = 0xffffffff;
  for (let i = 0; i < buf.length; i++) {
    let c = (crc ^ buf[i]) & 0xff;
    for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
    crc = (crc >>> 8) ^ c;
  }
  return (crc ^ 0xffffffff) >>> 0;
}

function chunk(type, data) {
  const out = Buffer.alloc(12 + data.length);
  out.writeUInt32BE(data.length, 0);
  out.write(type, 4, 'latin1');
  Buffer.from(data).copy(out, 8);
  out.writeUInt32BE(crc32(out.subarray(4, 8 + data.length)), 8 + data.length);
  return out;
}

function png(size) {
  const stride = size * 4 + 1;
  const raw = Buffer.alloc(stride * size);
  const r = size * 0.22; // corner radius
  for (let y = 0; y < size; y++) {
    for (let x = 0; x < size; x++) {
      const o = y * stride + 1 + x * 4;
      const u = x / size;
      const v = y / size;
      const dx = Math.max(r - x, 0, x - (size - 1 - r));
      const dy = Math.max(r - y, 0, y - (size - 1 - r));
      let px = [0, 0, 0, 0];
      if (dx * dx + dy * dy <= r * r) {
        px = [37, 99, 235, 255];
        const inPage = u > 0.3 && u < 0.7 && v > 0.2 && v < 0.8;
        const fold = u > 0.58 && v < 0.32 && u - 0.58 > v - 0.2;
        if (inPage) px = fold ? [191, 219, 254, 255] : [255, 255, 255, 255];
        const line = [0.42, 0.52, 0.62].some((ly) => Math.abs(v - ly) < 0.02) && u > 0.36 && u < 0.64;
        if (inPage && !fold && line) px = [37, 99, 235, 255];
      }
      raw.set(px, o);
    }
  }
  const ihdr = Buffer.alloc(13);
  ihdr.writeUInt32BE(size, 0);
  ihdr.writeUInt32BE(size, 4);
  ihdr[8] = 8;
  ihdr[9] = 6;
  return Buffer.concat([
    Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
    chunk('IHDR', ihdr),
    chunk('IDAT', zlibSync(raw)),
    chunk('IEND', Buffer.alloc(0)),
  ]);
}

mkdirSync('public/icons', { recursive: true });
for (const s of [192, 512]) writeFileSync(`public/icons/icon-${s}.png`, png(s));
console.log('icons written');
