import type { Page } from '@playwright/test';
import { expect, test } from './app';

const phone = { width: 360, height: 740 };

async function openBlockForm(page: Page) {
    await page.goto('/rooms');
    await page.getByRole('rowheader').first().getByRole('link').click();
    await page.getByRole('button', { name: 'Tutup untuk sementara' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Mulai').fill('2027-03-01T08:00');
    await dialog.getByLabel('Sampai').fill('2027-03-01T10:00');
    await dialog.getByLabel('Alasan').fill('Uji coba');

    return dialog;
}

test.describe('the menu', () => {
    test.use({ person: 'mahasiswa' });

    test('opens on a phone, and leads to the title of the next page', async ({
        page,
    }) => {
        await page.setViewportSize(phone);
        await page.goto('/dashboard');
        const button = page.getByRole('button', { name: 'Buka menu' });
        const menu = page.getByRole('dialog', { name: 'Menu utama' });

        await button.click();
        await expect(menu).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(menu).toBeHidden();
        await expect(button).toBeFocused();

        // Next to the menu.
        await button.click();
        await page.mouse.click(phone.width - 10, phone.height / 2);
        await expect(menu).toBeHidden();

        await button.click();
        await menu.getByRole('link', { name: 'Ruang' }).click();
        await expect(page).toHaveURL('/rooms');
        await expect(menu).toBeHidden();
        await expect(
            page.getByRole('heading', { level: 1, name: 'Ruang' }),
        ).toBeFocused();
    });

    test('can be small, and stays small', async ({ page }) => {
        await page.goto('/dashboard');
        const menu = page.getByRole('navigation', { name: 'Menu utama' });
        const width = async () => (await menu.boundingBox())?.width ?? 0;
        const before = await width();

        await page.getByRole('button', { name: 'Perkecil menu' }).click();
        expect(await width()).toBeLessThan(before / 2);
        await expect(menu.getByText('Peta kampus')).toBeVisible();

        await page.reload();
        expect(await width()).toBeLessThan(before / 2);

        await page.getByRole('button', { name: 'Perlebar menu' }).click();
        expect(await width()).toBe(before);
    });

    test('your name opens a panel that also works with the keyboard', async ({
        page,
    }) => {
        await page.goto('/dashboard');
        const name = page.getByRole('button', { name: /Mahasiswa/ });
        const settings = page.getByRole('link', { name: 'Pengaturan akun' });

        await name.press('Enter');
        await expect(settings).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(settings).toBeHidden();
        await expect(name).toBeFocused();

        await name.click();
        await page.getByRole('heading', { level: 1 }).click();
        await expect(settings).toBeHidden();

        await name.click();
        await settings.click();
        await expect(page).toHaveURL('/settings/profile');
    });

    test('the one of the settings says which page is open', async ({
        page,
    }) => {
        await page.goto('/settings/appearance');
        const current = page
            .getByRole('navigation', { name: 'Pengaturan akun' })
            .locator('[aria-current="page"]');

        await expect(current).toHaveText(['Tampilan']);
        await page.getByRole('link', { name: 'Profil', exact: true }).click();
        await expect(current).toHaveText(['Profil']);
    });

    test('the keyboard can skip the menu', async ({ page }) => {
        await page.goto('/rooms');
        await page.keyboard.press('Tab');
        await expect(
            page.getByRole('link', { name: 'Langsung ke isi halaman' }),
        ).toBeFocused();
        await page.keyboard.press('Enter');
        await page.keyboard.press('Tab');
        await expect(
            page.getByLabel('Cari kode ruang atau gedung'),
        ).toBeFocused();
    });
});

test.describe('light and dark mode', () => {
    test.use({ colorScheme: 'light' });

    const toDark = (page: Page) =>
        page.getByRole('button', { name: 'Ganti ke mode gelap' });
    const toLight = (page: Page) =>
        page.getByRole('button', { name: 'Ganti ke mode terang' });
    const background = (page: Page) =>
        page.evaluate(() => getComputedStyle(document.body).backgroundColor);

    test.describe('for someone who is logged in', () => {
        test.use({ person: 'mahasiswa' });

        test('switch with one button, and stay on the next page', async ({
            page,
        }) => {
            await page.goto('/settings/appearance');
            const choice = page.locator('main button[aria-pressed="true"]');
            const light = await background(page);
            await expect(choice).toHaveText('Ikuti perangkat');

            await toDark(page).press('Enter');
            await expect(toLight(page)).toBeFocused();
            await expect(choice).toHaveText('Gelap');
            const dark = await background(page);
            expect(dark).not.toBe(light);

            // The server has to know it, or the next page is white at first.
            const next = await page.goto('/rooms');
            expect(await next!.text()).toMatch(/<html[^>]* class="dark"/);
            expect(await background(page)).toBe(dark);

            await toLight(page).click();
            await expect(toDark(page)).toBeVisible();
            expect(await background(page)).toBe(light);
        });
    });

    test.describe('before logging in, on a narrow phone', () => {
        test.use({
            viewport: { width: 320, height: 640 },
            hasTouch: true,
            isMobile: true,
        });

        test('have their button too', async ({ page }) => {
            for (const path of ['/', '/login']) {
                await page.goto(path);
                await toDark(page).tap();
                await toLight(page).tap();
                await expect(toDark(page)).toBeInViewport({ ratio: 1 });
                expect(
                    await page.evaluate(
                        () => document.documentElement.scrollWidth,
                    ),
                ).toBe(320);
            }
        });
    });
});

test('someone can log in and out', async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel('Email').fill('dosen@example.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL('/dashboard');

    await page.getByRole('button', { name: /Dosen/ }).click();
    await page.getByRole('button', { name: 'Keluar' }).click();
    await expect(page).toHaveURL('/');
    await page.goto('/dashboard');
    await expect(page).toHaveURL('/login');
});

test.describe('messages', () => {
    test.use({ person: 'ruang' });

    test('say what was saved and can be closed', async ({ page }) => {
        const dialog = await openBlockForm(page);
        await dialog.getByRole('button', { name: 'Tutup ruang' }).click();
        await expect(dialog).toBeHidden();

        const messages = page.getByRole('region', { name: 'Pemberitahuan' });
        await expect(messages).toContainText(/^Penutupan ruang .* disimpan/);
        await messages.getByRole('button', { name: 'Tutup' }).click();
        await expect(messages.getByRole('listitem')).toHaveCount(0);
    });
});

test.describe('when something fails', () => {
    test.use({
        person: 'ruang',
        expectedError: /status of 404|ERR_INTERNET_DISCONNECTED/,
    });

    test('an address that does not exist leads back', async ({ page }) => {
        await page.goto('/rooms/999999');
        await expect(
            page.getByRole('heading', { name: 'Halaman ini tidak ada' }),
        ).toBeVisible();
        await page.getByRole('link', { name: 'Beranda' }).click();
        await expect(page).toHaveURL('/dashboard');
        await expect(page.getByRole('heading', { level: 1 })).toBeFocused();
    });

    test('a form keeps what was typed without a connection', async ({
        page,
        context,
    }) => {
        const dialog = await openBlockForm(page);
        const save = dialog.getByRole('button', { name: 'Tutup ruang' });
        const messages = page.getByRole('region', {
            name: 'Pemberitahuan',
            includeHidden: true,
        });

        await context.setOffline(true);
        await save.click();
        await expect(messages).toContainText('Tidak ada koneksi ke server');
        await expect(dialog.getByLabel('Alasan')).toHaveValue('Uji coba');
        await context.setOffline(false);

        await save.click();
        await expect(dialog).toBeHidden();
        await expect(messages).toContainText(/Penutupan ruang .* disimpan/);
    });

    test('someone whose session ended hears why they have to log in', async ({
        page,
        context,
    }) => {
        const dialog = await openBlockForm(page);
        await context.clearCookies();
        await dialog.getByRole('button', { name: 'Tutup ruang' }).click();

        await expect(page).toHaveURL('/login');
        await expect(
            page.getByRole('region', { name: 'Pemberitahuan' }),
        ).toContainText('Belum tersimpan. Sesi Anda sudah berakhir');
    });
});
