// Génère les images sources (assets/) pour @capacitor/assets, et les icônes PWA
// du site (app/public/icons/), à partir de app/public/logo.svg.
import sharp from 'sharp';
import { readFileSync, mkdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../..', import.meta.url));
const svg = readFileSync(root + 'app/public/logo.svg', 'utf8');
const BG = '#fffdf9';
const DARK = '#26241f';

// Le logo contient sa propre carte arrondie bordée : pour l'icône on ne garde
// que le gribouillis, centré sur un fond plein (iOS/Android arrondissent eux-mêmes).
const glyph = svg.replace(/<rect[^>]*\/>/, '');
const render = (size, scale, bg) =>
  sharp(Buffer.from(glyph), { density: 1200 })
    .resize(Math.round(size * scale), Math.round(size * scale))
    .extend({ background: bg ?? { r: 0, g: 0, b: 0, alpha: 0 }, top: 0, bottom: 0, left: 0, right: 0 })
    .toBuffer()
    .then((buf) =>
      sharp({ create: { width: size, height: size, channels: 4, background: bg ?? { r: 0, g: 0, b: 0, alpha: 0 } } })
        .composite([{ input: buf, gravity: 'center' }])
        .png(),
    );

mkdirSync(root + 'mobile/assets', { recursive: true });
mkdirSync(root + 'app/public/icons', { recursive: true });

await (await render(1024, 0.78, BG)).flatten({ background: BG }).toFile(root + 'mobile/assets/icon-only.png');
await (await render(1024, 0.5)).toFile(root + 'mobile/assets/icon-foreground.png');
await sharp({ create: { width: 1024, height: 1024, channels: 3, background: BG } }).png().toFile(root + 'mobile/assets/icon-background.png');
await (await render(2732, 0.22, BG)).flatten({ background: BG }).toFile(root + 'mobile/assets/splash.png');
await (await render(2732, 0.22, DARK)).flatten({ background: DARK }).toFile(root + 'mobile/assets/splash-dark.png');

for (const size of [180, 192, 512]) {
  await (await render(size, 0.8, BG)).flatten({ background: BG }).toFile(root + `app/public/icons/icon-${size}.png`);
}
console.log('Icônes générées.');
