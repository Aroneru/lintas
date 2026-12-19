import { test as base, expect } from '@playwright/test';
import type { BrowserContext, Page } from '@playwright/test';

/** The demo accounts, see database/seeders/DemoUserSeeder.php. */
type Person = 'admin' | 'penjadwal' | 'ruang' | 'mahasiswa';

type Cookies = Awaited<ReturnType<BrowserContext['storageState']>>;

const BLANK_TILE = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8/5+hHgAHggJ/PchI7wAAAABJRU5ErkJggg==',
    'base64',
);

async function signIn(page: Page, person: Person): Promise<Cookies> {
    await page.goto('/login');
    await page.getByLabel('Email').fill(`${person}@example.test`);
    await page.getByLabel('Kata sandi', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL('/dashboard');
    const cookies = await page.context().storageState();
    await page.close();

    return cookies;
}

/**
 * Use `test.use({ person: 'admin' })` to be signed in. Every test also fails
 * when the browser reports an error, unless `expectedError` matches it.
 */
export const test = base.extend<
    { person: Person | undefined; expectedError: RegExp | undefined },
    { cookies: Map<Person, Cookies> }
>({
    person: [undefined, { option: true }],
    expectedError: [undefined, { option: true }],

    // Signing in once per person is faster, and stays under the login limit.
    cookies: [
        // eslint-disable-next-line no-empty-pattern
        async ({}, use) => use(new Map()),
        { scope: 'worker' },
    ],

    storageState: async ({ browser, baseURL, cookies, person }, use) => {
        if (person && !cookies.has(person)) {
            const page = await browser.newPage({
                baseURL,
                javaScriptEnabled: true,
            });
            cookies.set(person, await signIn(page, person));
        }

        await use(person && cookies.get(person));
    },

    // No internet needed, and no load on OpenStreetMap. This is for all pages of
    // a test: the test server answers one request at a time, so real requests
    // for tiles would hold up everything else.
    context: async ({ context }, use) => {
        await context.route('**/test-tiles/**', (route) =>
            route.fulfill({ contentType: 'image/png', body: BLANK_TILE }),
        );
        await use(context);
    },

    page: async ({ page, expectedError }, use) => {
        const errors: string[] = [];
        page.on('pageerror', (error) => errors.push(String(error)));
        page.on('console', (message) => {
            if (
                message.type() === 'error' &&
                !expectedError?.test(message.text())
            ) {
                errors.push(message.text());
            }
        });

        await use(page);
        expect(errors).toEqual([]);
    },
});

export { expect };
