import { defineConfig } from '@playwright/test';

const url = process.env.BASE_URL ?? 'http://127.0.0.1:8001';
const files = 'storage/framework/testing/files';

/**
 * Tests in a real browser, for what can't be checked without one: the map,
 * the keyboard and small screens. They use the built files, so run
 * "npm run build:ssr" first.
 */
export default defineConfig({
    testDir: 'tests/Browser',
    outputDir: 'storage/framework/testing/browser',
    forbidOnly: Boolean(process.env.CI),
    // A busy computer needs longer, and that isn't a mistake in the app.
    timeout: 60_000,
    expect: { timeout: 15_000 },
    // The tests share one database.
    workers: 1,
    reporter: 'list',
    use: {
        baseURL: url,
        // CI downloads Chromium, other computers use the Chrome they have.
        channel: process.env.CI ? undefined : 'chrome',
        locale: 'id-ID',
        trace: 'retain-on-failure',
    },
    // Only when you don't choose another server with BASE_URL.
    webServer: process.env.BASE_URL
        ? undefined
        : [
              {
                  // Draws the first view of pages, see docs/decisions/0011.
                  command: 'node bootstrap/ssr/app.js',
                  url: 'http://127.0.0.1:13714/health',
                  env: { NODE_ENV: 'production' },
              },
              {
                  command: [
                      // Saved settings would win over the ones below, and
                      // the next command would then empty your own database.
                      'php artisan config:clear',
                      'php artisan migrate:fresh --seed --force',
                      // A test that was stopped can leave a file behind.
                      `node -e "fs.rmSync('${files}', { recursive: true, force: true })"`,
                      'php artisan serve --host=127.0.0.1 --port=8001 --no-reload',
                  ].join(' && '),
                  url: `${url}/up`,
                  timeout: 180_000,
                  reuseExistingServer: !process.env.CI,
                  env: {
                      APP_URL: url,
                      BCRYPT_ROUNDS: '4',
                      // Never your own data. The PHP tests use this database
                      // too, so don't run both at the same time.
                      DB_DATABASE: 'lintas_test',
                      // "composer dev" writes public/hot, and the pages would
                      // then need Vite's dev server instead of the built files.
                      HOT_FILE: 'storage/framework/testing/hot',
                      INERTIA_SSR_ENABLED: 'true',
                      INERTIA_SSR_THROW_ON_ERROR: 'true',
                      MAIL_MAILER: 'array',
                      MAP_TILE_URL: `${url}/test-tiles/{z}/{x}/{y}.png`,
                      PRIVATE_FILES: files,
                      // Schedules are checked right away, without a worker.
                      QUEUE_CONNECTION: 'sync',
                  },
              },
          ],
});
