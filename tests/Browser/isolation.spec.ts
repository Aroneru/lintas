import type { APIRequestContext } from '@playwright/test';
import { expect, test } from './app';

/**
 * On a server the app stays in memory between requests (Laravel Octane), and so
 * does the program that draws pages. Nothing of one person may show up for the
 * next one. That only means something against the app in Docker:
 *
 *   BASE_URL=http://127.0.0.1:8080 npx playwright test isolation
 */
test.describe('people never see something of each other', () => {
    const addresses = {
        student: 'mahasiswa@example.test',
        admin: 'admin@example.test',
    };

    test.use({ person: 'mahasiswa' });

    test('when they use the app at the same time', async ({
        browser,
        playwright,
        baseURL,
        request: student,
    }) => {
        // Without this, new pages get the student's cookies from Playwright.
        const nobody = { baseURL, storageState: { cookies: [], origins: [] } };

        const adminPage = await browser.newPage(nobody);
        await adminPage.goto('/login');
        await adminPage.getByLabel('Email').fill(addresses.admin);
        await adminPage
            .getByLabel('Kata sandi', { exact: true })
            .fill('password');
        await adminPage
            .getByRole('button', { name: 'Masuk', exact: true })
            .click();
        await adminPage.waitForURL('/dashboard');

        const englishPage = await browser.newPage(nobody);
        await englishPage.goto('/login');
        await englishPage.getByRole('button', { name: 'English' }).click();
        await expect(englishPage.locator('html')).toHaveAttribute('lang', 'en');
        const guest = await playwright.request.newContext(nobody);

        const read = async (who: APIRequestContext, path: string) =>
            (await who.get(path)).text();
        const checks = [
            async () => {
                const page = await read(student, '/dashboard');
                expect(page).toContain(addresses.student);
                expect(page).not.toContain(addresses.admin);
                expect(page).toContain('"manageUsers":false');
            },
            async () => {
                const page = await read(adminPage.request, '/dashboard');
                expect(page).toContain(addresses.admin);
                expect(page).not.toContain(addresses.student);
                expect(page).toContain('"manageUsers":true');
            },
            async () => {
                const page = await read(englishPage.request, '/login');
                expect(page).toContain('<html lang="en"');
                expect(page).toContain('Log in to your account');
            },
            // Pages for guests, also when something is wrong.
            ...[
                ['/login', 'Masuk ke akun Anda'],
                ['/', 'Jadwal kuliah yang sempat dijalani'],
                ['/tidak-ada', 'Halaman ini tidak ada'],
            ].map(([path, drawn]) => async () => {
                const page = await read(guest, path);
                expect(page).toContain('<html lang="id"');
                expect(page).toContain(drawn);
                expect(page).not.toContain('@example.test');
                expect(page).not.toContain('"manageUsers":true');
            }),
        ];

        for (let round = 0; round < 20; round++) {
            await Promise.all(checks.map((check) => check()));
        }
    });
});
