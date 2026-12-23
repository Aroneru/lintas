import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { local } from 'laravel-vite-plugin/fonts';
import { fileURLToPath } from 'node:url';
import { defineConfig, lazyPlugins } from 'vite-plus';

const isTest = process.env.VITEST === 'true';

export default defineConfig({
    plugins: lazyPlugins(() =>
        isTest
            ? [react({ compiler: true })]
            : [
                  laravel({
                      input: [
                          'resources/css/app.css',
                          // One file per language, so people download only theirs.
                          'resources/js/i18n/id.ts',
                          'resources/js/i18n/en.ts',
                          'resources/js/app.tsx',
                      ],
                      ssr: 'resources/js/app.tsx',
                      refresh: true,
                      // Our own files. With the plugin's bunny(), browsers
                      // download every font twice, as .woff2 and as .woff.
                      fonts: [
                          local('Barlow', {
                              variants: [400, 500, 600].map((weight) => ({
                                  src: `resources/fonts/barlow-${weight}.woff2`,
                                  weight,
                              })),
                              // Most text uses this one. The others may come a
                              // moment later, or they would hold up the page.
                              preload: [{ weight: 400 }],
                          }),
                          local('Barlow Semi Condensed', {
                              variants: [
                                  {
                                      src: 'resources/fonts/barlow-semi-condensed-600.woff2',
                                      weight: 600,
                                  },
                              ],
                              preload: false,
                          }),
                      ],
                  }),
                  inertia(),
                  {
                      // So the program that draws pages on the server works
                      // without node_modules.
                      name: 'server-bundle-with-packages',
                      config: (_, { isSsrBuild }) =>
                          isSsrBuild ? { ssr: { noExternal: true } } : null,
                  },
                  react({ compiler: true }),
                  tailwindcss(),
                  wayfinder({
                      formVariants: true,
                  }),
              ],
    ),
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
            '@lang': fileURLToPath(new URL('./lang', import.meta.url)),
        },
    },
    test: {
        environment: 'jsdom',
        include: ['resources/js/**/*.test.{ts,tsx}', 'tests/Speed/*.test.mjs'],
        setupFiles: ['resources/js/test/setup.ts'],
        restoreMocks: true,
    },
    server: {
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/data/**',
                '**/docs/**',
                '**/storage/**',
                '**/vendor/**',
            ],
        },
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.github/**',
            'README.md',
            'compose.yaml',
            'composer.json',
            'data/**',
            'docs/**',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});
