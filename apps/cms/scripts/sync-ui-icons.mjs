import { cpSync, mkdirSync, existsSync } from 'fs';
import { join, dirname } from 'path';
import { fileURLToPath } from 'url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const materialRoot = join(root, 'public', 'material-file-icons');
const channelRoot = join(root, 'public', 'channel-preset-icons');

const materialSrc = join(root, 'node_modules', 'material-icon-theme', 'icons');
const lucideSrc = join(root, 'node_modules', 'lucide-static', 'icons');
const simpleSrc = join(root, 'node_modules', 'simple-icons', 'icons');

function copyFile(src, dest) {
  mkdirSync(dirname(dest), { recursive: true });
  cpSync(src, dest);
}

mkdirSync(materialRoot, { recursive: true });
const materialFiles = [
  ['pdf.svg', 'pdf.svg'],
  ['table.svg', 'xlsx.svg'],
  ['javascript.svg', 'javascript.svg'],
  ['markdown.svg', 'markdown.svg'],
  ['folder.svg', 'folder.svg'],
];
for (const pair of materialFiles) {
  const from = join(materialSrc, pair[0]);
  if (!existsSync(from)) {
    throw new Error('material-icon-theme: нет ' + pair[0]);
  }
  copyFile(from, join(materialRoot, pair[1]));
}

const lucideFiles = ['message-circle.svg', 'hash.svg'];
for (const name of lucideFiles) {
  const from = join(lucideSrc, name);
  if (!existsSync(from)) {
    throw new Error('lucide-static: нет ' + name);
  }
  copyFile(from, join(channelRoot, 'lucide', name));
}

const simpleMap = {
  'telegram.svg': 'telegram',
  'slack.svg': 'slack',
};
for (const [file, slug] of Object.entries(simpleMap)) {
  const from = join(simpleSrc, slug + '.svg');
  if (!existsSync(from)) {
    throw new Error('simple-icons: нет ' + slug);
  }
  copyFile(from, join(channelRoot, 'simple-icons', file));
}

console.log('ui-icons: material-file-icons/, channel-preset-icons/');