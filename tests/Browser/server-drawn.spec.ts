import { readdirSync } from 'node:fs';
import { expect, test } from './app';
import type { Person } from './app';

/**
 * The server draws the first view of a page, so people can already read it
 * while its scripts are on their way (ADR 0011). These are all pages in
 * resources/js/pages: who can open each one, and where.
 */
const pages: Record<string, [person: Person | undefined, path: string]> = {
    'auth/confirm-password': ['mahasiswa', '/user/confirm-password'],
    'auth/forgot-password': [undefined, '/forgot-password'],
    'auth/login': [undefined, '/login'],
    'auth/reset-password': [undefined, '/reset-password/x'],
    'change-log/index': ['admin', '/change-log'],
    'classes/form': ['penjadwal', '/schedules/1/classes/1/edit'],
    'classes/index': ['penjadwal', '/schedules/1/classes'],
    dashboard: ['mahasiswa', '/dashboard'],
    error: [undefined, '/tidak-ada'],
    'groups/form': ['penjadwal', '/groups/1/edit'],
    'groups/index': ['penjadwal', '/groups'],
    'lecturers/form': ['penjadwal', '/lecturers/5/edit'],
    'lecturers/index': ['penjadwal', '/lecturers'],
    'map/index': ['mahasiswa', '/map/dramaga'],
    'rooms/form': ['admin', '/rooms/create'],
    'rooms/import': ['admin', '/rooms/import'],
    'rooms/index': ['mahasiswa', '/rooms'],
    'rooms/show': ['mahasiswa', '/rooms/1'],
    'rules/edit': ['penjadwal', '/rules'],
    'schedules/import': ['penjadwal', '/schedules/import'],
    'schedules/index': ['penjadwal', '/schedules'],
    'schedules/moves': ['penjadwal', '/schedules/1/moves'],
    'schedules/show': ['penjadwal', '/schedules/1'],
    'settings/appearance': ['mahasiswa', '/settings/appearance'],
    'settings/profile': ['mahasiswa', '/settings/profile'],
    'settings/security': ['mahasiswa', '/settings/security'],
    'terms/form': ['penjadwal', '/terms/1/edit'],
    'terms/index': ['penjadwal', '/terms'],
    'travel/index': ['mahasiswa', '/travel?peak=1'],
    'travel/settings': ['admin', '/travel/settings'],
    'travel/show': ['mahasiswa', '/travel/1/2'],
    'users/index': ['admin', '/users'],
    welcome: [undefined, '/'],
};

/** No demo account is in the state for these. */
const outOfReach = ['auth/two-factor-challenge', 'auth/verify-email'];

test('every page is in the list above', () => {
    const files = readdirSync('resources/js/pages', { recursive: true })
        .map((file) => String(file).replaceAll('\\', '/'))
        .filter((file) => file.endsWith('.tsx'))
        .map((file) => file.replace('.tsx', ''));

    expect([...Object.keys(pages), ...outOfReach].sort()).toEqual(files.sort());
});

test.describe('the browser agrees with what the server drew on', () => {
    // Missing tiles don't matter here, and the page for unknown addresses
    // comes with "not found".
    test.use({ expectedError: /^Failed to load resource/ });

    for (const [name, [person, path]] of Object.entries(pages)) {
        test.describe(`the page ${name},`, () => {
            test.use({ person });

            test(path, async ({ page }) => {
                await page.goto(path);

                if (name === 'settings/security') {
                    await page
                        .getByLabel('Kata sandi', { exact: true })
                        .fill('password');
                    await page.keyboard.press('Enter');
                    await expect(
                        page.getByRole('heading', { name: 'Ganti kata sandi' }),
                    ).toBeVisible();
                    await page.reload();
                }

                const { component, drawn } = await page.evaluate(() => ({
                    component: JSON.parse(
                        document.querySelector('script[data-page]')!
                            .textContent!,
                    ).component as string,
                    drawn: document
                        .querySelector('#app')!
                        .hasAttribute('data-server-rendered'),
                }));
                expect(component).toBe(name);
                expect(drawn).toBe(true);

                // Only then React says what it couldn't match, as an error in
                // the browser. Every test fails on those.
                await page.waitForFunction(() => {
                    const [, root] =
                        Object.entries(document.querySelector('#app')!).find(
                            ([key]) => key.startsWith('__reactContainer$'),
                        ) ?? [];

                    return (
                        root?.stateNode.current.memoizedState.isDehydrated ===
                        false
                    );
                });
            });
        });
    }
});

test.describe('without scripts, the server still shows', () => {
    test.use({ javaScriptEnabled: false });

    test('a login form that works', async ({ page }) => {
        await page.goto('/login');
        await page.getByLabel('Email').fill('mahasiswa@example.test');
        await page.getByLabel('Kata sandi', { exact: true }).fill('password');
        await page.getByRole('button', { name: 'Masuk', exact: true }).click();

        await expect(page).toHaveURL('/dashboard');
    });

    test.describe('to someone who has to go somewhere', () => {
        test.use({ person: 'mahasiswa' });

        test('a form that finds the travel time', async ({ page }) => {
            await page.goto('/travel');
            await page
                .getByLabel('Dari', { exact: true })
                .selectOption('Cilibende');
            await page
                .getByLabel('Ke', { exact: true })
                .selectOption('Baranangsiang');
            await page.getByRole('button', { name: 'Lihat waktunya' }).click();

            await expect(page).toHaveURL(/\/travel\/\d+\/\d+$/);
            await expect(
                page.getByRole('region', { name: 'Di luar jam sibuk' }),
            ).toContainText(/\d+ menit/);
        });
    });

    test.describe('to someone who opens a map', () => {
        test.use({ person: 'mahasiswa' });

        test('a drawing of the campus where the map goes', async ({ page }) => {
            await page.goto('/map/dramaga');
            const drawing = page.locator(
                '#campus-map img[src^="data:image/svg+xml"]',
            );

            await expect(drawing).toBeVisible();
            await expect
                .poll(() =>
                    drawing.evaluate(
                        (image: HTMLImageElement) => image.naturalWidth,
                    ),
                )
                .toBeGreaterThan(0);
            await expect(page.locator('#campus-map')).toContainText(
                'Memuat peta',
            );
        });
    });

    for (const [name, [person, path]] of Object.entries(pages)) {
        test.describe(`the page ${name},`, () => {
            test.use({ person, expectedError: /^Failed to load resource/ });

            test(path, async ({ page }) => {
                await page.goto(path);
                await expect(
                    page.getByRole('heading', { level: 1 }),
                ).toBeVisible();
            });
        });
    }
});
