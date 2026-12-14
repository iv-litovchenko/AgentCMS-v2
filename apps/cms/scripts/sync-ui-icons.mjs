import { cpSync, mkdirSync, existsSync, readdirSync } from 'fs';
import { join, dirname } from 'path';
import { fileURLToPath } from 'url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const materialRoot = join(root, 'public', 'material-file-icons');
const channelRoot = join(root, 'public', 'channel-preset-icons');
const materialManifestDest = join(root, 'resources', 'cms', 'ui', 'material-file-icons.json');

const materialSrc = join(root, 'node_modules', 'material-icon-theme', 'icons');
const materialManifestSrc = join(root, 'node_modules', 'material-icon-theme', 'dist', 'material-icons.json');
const lucideSrc = join(root, 'node_modules', 'lucide-static', 'icons');
const simpleSrc = join(root, 'node_modules', 'simple-icons', 'icons');

function copyFile(src, dest) {
  mkdirSync(dirname(dest), { recursive: true });
  cpSync(src, dest);
}

mkdirSync(materialRoot, { recursive: true });
if (!existsSync(materialManifestSrc)) {
  throw new Error('material-icon-theme: нет dist/material-icons.json');
}
copyFile(materialManifestSrc, materialManifestDest);
for (const name of readdirSync(materialSrc)) {
  if (!name.endsWith('.svg')) {
    continue;
  }
  copyFile(join(materialSrc, name), join(materialRoot, name));
}
const tableIcon = join(materialRoot, 'table.svg');
if (existsSync(tableIcon)) {
  copyFile(tableIcon, join(materialRoot, 'xlsx.svg'));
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