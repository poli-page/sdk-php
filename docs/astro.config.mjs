import { defineConfig } from 'astro/config';
import { fileURLToPath } from 'node:url';
import mdx from '@astrojs/mdx';
import starlight from '@astrojs/starlight';
import { unified } from '@astrojs/markdown-remark';

import {
  polipagePreset,
  PROFILES,
  enforcePageShape,
  canonicalSlugs,
} from './src/preset/index.js';
import { withTheme } from './src/preset/theme/with-theme.js';
import { rehypeInlineCodeBreaks } from './src/preset/theme/inline-code-breaks.js';

// The preset lives at docs/src/preset/. It's vendored from the
// sdk-docs-preset reference repo; see docs/src/preset/README.md.
// The `@preset` alias is what every MDX file uses to import shared
// components (e.g. `@preset/components/ApiKeyCallout.astro`) and the
// shared CSS path (`@preset/styles/poli-page.css`).
const presetRoot = fileURLToPath(new URL('./src/preset', import.meta.url));

// The pages show the PHP files of the repository's `examples/`, which the test
// suite runs: `import quickStart from '@examples/docs/quick-start.php?raw'`.
const examplesRoot = fileURLToPath(new URL('../examples', import.meta.url));

// The files load the autoloader from inside this repository; the page shows the
// line of a script at the root of the reader's project.
const readersAutoload = {
  name: 'readers-autoload',
  transform(code, id) {
    if (!id.endsWith('.php?raw')) return;
    return { code: code.replace(/\/(\.\.\/)+vendor\/autoload\.php/g, '/vendor/autoload.php'), map: null };
  },
};

// The site has no home page (`/` redirects to Install), so `index.mdx` is not a
// required page. Filter it out of the profile before the lint is built; the
// preset itself stays untouched.
PROFILES.sdk.requiredPages = PROFILES.sdk.requiredPages.filter((p) => p !== 'index.mdx');

// The page-set lint, with the SDK profile (the default). It goes in both places:
// `markdown.processor` lints `.md` pages, `mdx()` lints `.mdx` pages.
const lint = [enforcePageShape, canonicalSlugs];

// Run `astro build` from this folder (`npm run build` in docs/): the preset
// and the lint read the pages from the working directory.
export default defineConfig({
  site: 'https://poli-page.github.io',
  base: '/sdk-php',
  // The site has no home page: `/` opens on the Install page.
  redirects: { '/': '/sdk-php/getting-started/install/' },
  vite: {
    plugins: [readersAutoload],
    resolve: {
      alias: { '@preset': presetRoot, '@examples': examplesRoot },
    },
  },
  markdown: {
    // The theme's plugin keeps inline code chips whole and lets wide tables scroll.
    // `.mdx` pages inherit it from here: a `rehypePlugins` on `mdx()` would replace
    // the list Starlight adds to (code blocks, heading anchor links).
    processor: unified({ remarkPlugins: lint, rehypePlugins: [rehypeInlineCodeBreaks] }),
  },
  integrations: [
    starlight(
      withTheme(
        polipagePreset({
          language: 'php',
          repo: 'poli-page/sdk-php',
          package: { kind: 'composer', name: 'poli-page/sdk' },
          minRuntime: '8.3',
        }),
      ),
    ),
    // After starlight(), so Starlight uses this mdx() instead of its own.
    mdx({ optimize: true, gfm: true, remarkPlugins: lint }),
  ],
});
