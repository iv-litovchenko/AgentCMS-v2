import { mkdirSync, writeFileSync } from 'fs';
import { join, dirname } from 'path';
import { fileURLToPath } from 'url';
import { Document, Packer, Paragraph, TextRun } from 'docx';
import * as XLSX from 'xlsx';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const outDir = join(root, 'public', 'demo-assets');
mkdirSync(outDir, { recursive: true });

const doc = new Document({
  sections: [
    {
      children: [
        new Paragraph({
          children: [new TextRun({ text: 'Agent CMS — тест Mammoth', bold: true })],
        }),
        new Paragraph({
          children: [new TextRun('Просмотр DOCX в Document Viewer (демо).')],
        }),
      ],
    },
  ],
});

const docxBuf = await Packer.toBuffer(doc);
writeFileSync(join(outDir, 'sample.docx'), docxBuf);

const wb = XLSX.utils.book_new();
const ws = XLSX.utils.aoa_to_sheet([
  ['Колонка A', 'Колонка B'],
  ['demo', 1],
]);
XLSX.utils.book_append_sheet(wb, ws, 'Sheet1');
writeFileSync(join(outDir, 'sample.xlsx'), XLSX.write(wb, { type: 'buffer', bookType: 'xlsx' }));

const pngBase64 =
  'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAYAAACNMs+9AAAAFUlEQVR42mP8z8BQzwAEjDAGNgIABQgBftd7kQAAAABJRU5ErkJggg==';
writeFileSync(join(outDir, 'thumb-a.png'), Buffer.from(pngBase64, 'base64'));
writeFileSync(join(outDir, 'thumb-b.png'), Buffer.from(pngBase64, 'base64'));

console.log('demo-assets: sample.docx, sample.xlsx, thumb-*.png');