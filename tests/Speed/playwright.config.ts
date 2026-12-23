import { defineConfig, devices } from '@playwright/test';
import { channel } from './phone.mjs';

/** For the app in Docker, see lighthouse.mjs. Start it with "npm run taps". */
export default defineConfig({
    testDir: '.',
    testMatch: '*.spec.ts',
    outputDir: '../../storage/framework/testing/speed',
    // This is about taps. Loading may take long on such a slow phone, and
    // lighthouse.mjs measures that.
    timeout: 120_000,
    expect: { timeout: 30_000 },
    workers: 1,
    reporter: 'list',
    use: {
        ...devices['Pixel 7'],
        baseURL: process.env.SPEED_URL ?? 'http://127.0.0.1:8080',
        channel,
        locale: 'id-ID',
    },
});
