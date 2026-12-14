// Builds resources/dist/media-library.css: only the utilities the package's
// views use, resolved against the host's Filament theme variables (so the
// library follows the panel's primary colour and light/dark mode).
//
//   node packages/mizbanha/filament-media-library/build-css.mjs   (from the host app root)
import { compile, optimize } from '@tailwindcss/node';
import { Scanner } from '@tailwindcss/oxide';
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const pkg = dirname(fileURLToPath(import.meta.url));
const host = resolve(pkg, '../../..');

// Filament's colour tokens (primary, gray, danger, …) as a reference-only theme.
const filamentCss = readFileSync(join(host, 'vendor/filament/support/resources/css/index.css'), 'utf8');
const themeBlock = filamentCss.match(/@theme inline \{[\s\S]*?\n\}/)?.[0];
if (!themeBlock) throw new Error('Filament @theme block not found');

const source = [
    '@import "tailwindcss/theme.css" theme(reference);',
    themeBlock.replace('@theme inline {', '@theme inline reference {'),
    '@custom-variant dark (&:where(.dark, .dark *));',
    '@import "tailwindcss/utilities.css";',
].join('\n');

const compiler = await compile(source, { base: host, onDependency: () => {} });
const scanner = new Scanner({ sources: [{ base: join(pkg, 'resources/views'), pattern: '**/*.blade.php', negated: false }] });
const css = compiler.build(scanner.scan());
const { code } = optimize(css, { minify: true });

mkdirSync(join(pkg, 'resources/dist'), { recursive: true });
writeFileSync(join(pkg, 'resources/dist/media-library.css'), code);
console.log(`media-library.css: ${(code.length / 1024).toFixed(1)} KB`);
