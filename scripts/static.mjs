import { cpSync, mkdirSync, statSync } from 'node:fs';
import { extname } from 'node:path';

mkdirSync('dist', { recursive: true });
cpSync('public/assets', 'dist/assets', {
  recursive: true,
  filter: path => statSync(path).isDirectory() || [ '.css', '.js', '.jpg', '.png', '.svg', '.webp', '.woff2'].includes(extname(path))
});
