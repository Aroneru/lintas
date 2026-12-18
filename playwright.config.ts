import { defineConfig } from '@playwright/test';

const url = 'http://127.0.0.1:8001';

/**
 * Tests in a real browser, for what can't be checked without one: the map,
 * the keyboard and small screens. They use the built files, so run
 * "npm run build" first.
 */
export default defineConfig({
    testDir: 'tests/Browser',
    outputDir: 'storage/framework/testing/browser',
    forbidOnly: Boolean(process.env.CI),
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
    webServer: {
        command: [
            'php artisan migrate:fresh --seed --force',
            'php artisan serve --host=127.0.0.1 --port=8001 --no-reload',
        ].join(' && '),
        url: `${url}/up`,
        timeout: 180_000,
        reuseExistingServer: !process.env.CI,
        env: {
            APP_URL: url,
            BCRYPT_ROUNDS: '4',
            // Never your own data. The PHP tests use this database too, so
            // don't run both at the same time.
            DB_DATABASE: 'lintas_test',
            MAIL_MAILER: 'array',
            MAP_TILE_URL: `${url}/test-tiles/{z}/{x}/{y}.png`,
        },
    },
});
