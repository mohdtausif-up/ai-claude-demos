import { PDFDocument } from 'pdf-lib';
import { describe, expect, it } from 'vitest';
import { repairPdf } from '../repair';

const latin1 = (bytes: Uint8Array) => new TextDecoder('latin1').decode(bytes);
const bytesOf = (text: string) => new TextEncoder().encode(text);

async function classicPdf(pages = 3): Promise<string> {
  const doc = await PDFDocument.create();
  for (let i = 0; i < pages; i++) doc.addPage([300 + i, 400]);
  return latin1(await doc.save({ useObjectStreams: false }));
}

const sizes = async (bytes: Uint8Array) => (await PDFDocument.load(bytes)).getPages().map((p) => Math.round(p.getWidth()));

describe('repairPdf', () => {
  it('rewrites a file whose startxref pointer is wrong', async () => {
    const damaged = (await classicPdf()).replace(/startxref\s+\d+/, 'startxref\n7');
    expect(await sizes(await repairPdf(bytesOf(damaged)))).toEqual([300, 301, 302]);
  });

  it('rewrites a file whose xref offsets are garbage', async () => {
    const damaged = (await classicPdf()).replace(/(\d{10}) 00000 n/g, '0000000009 00000 n');
    expect(await sizes(await repairPdf(bytesOf(damaged)))).toEqual([300, 301, 302]);
  });

  it('reconstructs a trailer when the end of the file was cut off', async () => {
    const good = await classicPdf();
    const truncated = good.slice(0, good.lastIndexOf('xref')); // loses xref table, trailer, startxref
    expect(await sizes(await repairPdf(bytesOf(truncated)))).toEqual([300, 301, 302]);
  });

  it('rebuilds a page tree whose /Pages link was destroyed', async () => {
    const damaged = (await classicPdf()).replace('/Pages ', '/Pagex ');
    expect(await sizes(await repairPdf(bytesOf(damaged)))).toEqual([300, 301, 302]);
  });

  it('fails clearly when no document structure can be found', async () => {
    await expect(repairPdf(bytesOf('%PDF-1.4\nnothing useful here at all'))).rejects.toThrow(/Too much of this file is damaged/);
  });

  it('refuses things that are not PDFs at all', async () => {
    await expect(repairPdf(bytesOf('just some text'))).rejects.toThrow(/doesn't look like a PDF/);
  });

  it('passes a healthy file through as an equivalent document', async () => {
    const out = await repairPdf(bytesOf(await classicPdf(2)));
    expect(await sizes(out)).toEqual([300, 301]);
  });
});
