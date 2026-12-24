import { expect, test } from './app';

/**
 * The server draws the first view of a page, so people can already read it
 * while its scripts are on their way (ADR 0011). Here the scripts never come.
 * The other tests fail when the browser doesn't agree with what was drawn.
 */
test.describe('without scripts, the server still shows', () => {
    test.use({ javaScriptEnabled: false });

    const pages = [
        { person: undefined, paths: ['/', '/login'] },
        {
            person: 'mahasiswa',
            paths: [
                '/dashboard',
                '/map/dramaga',
                '/rooms',
                '/settings/profile',
                '/travel?peak=1',
                '/travel/1/2',
            ],
        },
        {
            person: 'admin',
            paths: ['/users', '/change-log', '/rooms/create', '/rooms/import'],
        },
    ] as const;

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

    for (const { person, paths } of pages) {
        test.describe(`to ${person ?? 'guests'}`, () => {
            test.use({ person });

            for (const path of paths) {
                test(path, async ({ page }) => {
                    await page.goto(path);
                    await expect(
                        page.getByRole('heading', { level: 1 }),
                    ).toBeVisible();
                });
            }
        });
    }
});
