import type { Page } from '@playwright/test';
import { expect, test } from './app';

const map = (page: Page) => page.getByRole('application');
const point = (page: Page) =>
    page.locator('.marker-icon:not(.marker-icon-middle)');
/** Only there when it's open. In the list, its zone has a heading of level 3. */
const gwwTitle = (page: Page) =>
    page.getByRole('heading', { level: 2, name: 'GWW Graha Widya Wisuda' });
/**
 * Whether the map has moved to one building. On its way there, a click would
 * hit another place. The scale only changes when the map has arrived.
 */
const zoomedIn = (page: Page) => map(page).getByText('50 m', { exact: true });

/** Clicks next to the middle of the map. Positive is right and down. */
async function clickMap(page: Page, right: number, down: number) {
    const box = (await map(page).boundingBox())!;
    await page.mouse.click(
        box.x + box.width / 2 + right,
        box.y + box.height / 2 + down,
    );
}

/** The same outline, about 11 metres further east. */
function moved(geojson: string): string {
    const shape = JSON.parse(geojson) as { coordinates: number[][][] };
    shape.coordinates = shape.coordinates.map((ring) =>
        ring.map(([longitude, latitude]) => [longitude + 0.0001, latitude]),
    );

    return JSON.stringify(shape);
}

/** Opens Graha Widya Wisuda, with the map zoomed in on it. */
async function openGww(page: Page) {
    await page.goto('/map/dramaga');
    await page.getByLabel('Cari gedung atau zona').fill('gww');
    await page
        .getByRole('link', { name: 'GWW Graha Widya Wisuda' })
        .last()
        .click();
    await expect(gwwTitle(page)).toBeFocused();
    await expect(zoomedIn(page)).toBeVisible();
}

test.describe('looking around', () => {
    test.use({ person: 'mahasiswa' });

    test('a place can be chosen in the list and on the map', async ({
        page,
    }) => {
        await openGww(page);
        await expect(page).toHaveURL(/\/map\/dramaga\?building=\d+$/);
        await expect(page.getByRole('button', { name: 'Ubah' })).toBeHidden();

        await page.getByRole('button', { name: 'Kembali ke daftar' }).click();
        await expect(page).toHaveURL(/\/map\/dramaga$/);
        // The search is still there, and focus is back on the same link.
        await expect(page.getByLabel('Cari gedung atau zona')).toHaveValue(
            'gww',
        );
        await expect(
            page.getByRole('link', { name: 'GWW Graha Widya Wisuda' }).last(),
        ).toBeFocused();

        await clickMap(page, 0, 0);
        await expect(gwwTitle(page)).toBeVisible();

        await page.goBack();
        await expect(page.getByLabel('Cari gedung atau zona')).toBeVisible();
    });

    test('the back button brings the list back as it was', async ({ page }) => {
        const search = page.getByLabel('Cari gedung atau zona');
        const link = page
            .getByRole('link', { name: 'GWW Graha Widya Wisuda' })
            .last();
        await openGww(page);

        await page.goBack();
        await expect(search).toHaveValue('gww');
        await expect(link).toBeFocused();

        await page.goForward();
        await expect(gwwTitle(page)).toBeFocused();
        await expect(zoomedIn(page)).toBeVisible();
        await page.getByRole('button', { name: 'Kembali ke daftar' }).click();
        await expect(search).toHaveValue('gww');
        await expect(link).toBeFocused();

        // Also after a place was chosen on the map.
        await search.fill('perpustakaan');
        await clickMap(page, 0, 0);
        await expect(gwwTitle(page)).toBeVisible();
        await page.goBack();
        await expect(search).toHaveValue('perpustakaan');

        // Every campus has its own list.
        await page
            .getByRole('navigation', { name: 'Pilih kampus' })
            .getByRole('link', { name: 'Sukabumi' })
            .click();
        await expect(page).toHaveURL('/map/sukabumi');
        await expect(search).toHaveValue('');
    });

    test('a link to a place opens that place', async ({ page }) => {
        await openGww(page);
        await page.reload();

        await expect(gwwTitle(page)).toBeVisible();
    });

    test('changing campus shows the other campus', async ({ page }) => {
        await page.goto('/map');
        await page
            .getByRole('navigation', { name: 'Pilih kampus' })
            .getByRole('link', { name: 'Sukabumi' })
            .click();

        await expect(page).toHaveURL('/map/sukabumi');
        await expect(
            page.getByRole('heading', { level: 1, name: /Sukabumi/ }),
        ).toBeVisible();
        await expect(page.getByText(/^\d+ gedung, 1 zona/)).toBeVisible();
    });

    test('the map can be left while it still moves', async ({ page }) => {
        await page.goto('/map/dramaga');
        const rooms = page
            .getByRole('navigation', { name: 'Menu utama' })
            .getByRole('link', { name: 'Ruang' });
        // Loaded ahead, so the next page replaces the map at once.
        const ahead = page.waitForResponse((answer) =>
            answer.url().endsWith('/rooms'),
        );
        await rooms.hover();
        await ahead;

        await page.getByRole('button', { name: 'Perbesar' }).click();
        await rooms.click();
        await expect(
            page.getByRole('heading', { level: 1, name: 'Ruang' }),
        ).toBeVisible();
        // Leaflet ends a zoom 250 ms after it began.
        await page.waitForTimeout(400);
    });

    test('shapes and list still work when the background fails', async ({
        page,
    }) => {
        await page.route('**/test-tiles/**', (route) =>
            route.fulfill({ status: 200, contentType: 'image/png', body: '' }),
        );
        await page.goto('/map');
        await expect(
            page.getByText('Latar peta tidak bisa dimuat.'),
        ).toBeVisible();
        await expect(page.getByLabel('Cari gedung atau zona')).toBeVisible();
    });

    test.describe('when the code of the map cannot load', () => {
        test.use({ expectedError: /ERR_FAILED/ });

        test('the drawing of the campus and the list stay', async ({
            page,
        }) => {
            await page.route(/\/campus-map-[\w-]+\.js$/, (route) =>
                route.abort(),
            );
            await page.goto('/map/dramaga');

            await expect(
                page.getByText(
                    'Peta tidak bisa dimuat. Daftar tempat tetap bisa dipakai.',
                ),
            ).toBeVisible();
            await expect(
                page.locator('#campus-map img[src^="data:image/svg+xml"]'),
            ).toBeVisible();
            await page.getByLabel('Cari gedung atau zona').fill('gww');
            await expect(
                page.getByRole('link', { name: 'GWW Graha Widya Wisuda' }),
            ).not.toHaveCount(0);
        });
    });

    test.describe('on a phone', () => {
        test.use({
            viewport: { width: 360, height: 740 },
            hasTouch: true,
            isMobile: true,
        });

        test('choosing a place brings the map in sight', async ({ page }) => {
            await page.goto('/map/dramaga');
            const link = page.getByRole('link', { name: /Perpustakaan/ });
            await link.first().tap();

            await expect(page).toHaveURL(/building=\d+$/);
            await expect(map(page)).toBeInViewport({ ratio: 0.9 });

            const tooWide = await page.evaluate(
                () =>
                    document.documentElement.scrollWidth >
                    document.documentElement.clientWidth,
            );
            expect(tooWide).toBe(false);
        });
    });
});

test.describe('changing the map', () => {
    test.use({ person: 'penjadwal' });

    test('a building can be drawn, found and deleted', async ({ page }) => {
        await openGww(page);
        await page.getByRole('button', { name: 'Kembali ke daftar' }).click();
        await page.getByLabel('Cari gedung atau zona').fill('');
        await page.getByRole('button', { name: 'Tambah gedung' }).click();
        await expect(
            page.getByRole('heading', { name: 'Gedung baru' }),
        ).toBeFocused();

        await page.getByLabel('Nama gedung').fill('Gedung Uji Coba');
        await page.getByRole('button', { name: 'Simpan' }).click();
        await expect(
            page.getByText('Gambar dulu garis batasnya di peta'),
        ).toBeVisible();

        await expect(page.getByText('0 titik sejauh ini')).toBeVisible();
        // A point can also be on a place that is already there.
        await clickMap(page, 0, 0);
        await expect(page.getByText('1 titik sejauh ini')).toBeVisible();
        await page
            .getByRole('button', { name: 'Hapus titik terakhir' })
            .click();
        await expect(page.getByText('0 titik sejauh ini')).toBeVisible();
        await clickMap(page, 120, 60);
        await clickMap(page, 200, 60);
        await clickMap(page, 200, 120);
        await clickMap(page, 150, 160);
        await expect(page.getByText('4 titik sejauh ini')).toBeVisible();
        await page
            .getByRole('button', { name: 'Hapus titik terakhir' })
            .click();
        await clickMap(page, 120, 120);
        await page.getByRole('button', { name: 'Tutup garis' }).click();
        await expect(point(page)).toHaveCount(4);

        await page.getByRole('button', { name: 'Simpan' }).click();
        await expect(
            page.getByText('Gedung Gedung Uji Coba ditambahkan'),
        ).toBeVisible();
        await expect(
            page.getByRole('heading', { name: 'Gedung Uji Coba' }),
        ).toBeVisible();
        await expect(page.getByText('Digambar di Lintas')).toBeVisible();
        await expect(point(page)).toHaveCount(0);

        await page.getByRole('button', { name: 'Hapus gedung' }).click();
        await page
            .getByRole('dialog')
            .getByRole('button', { name: 'Hapus' })
            .click();
        await expect(page.getByText('Gedung dihapus')).toBeVisible();
        await page.getByLabel('Cari gedung atau zona').fill('uji coba');
        await expect(
            page.getByText(/^Tidak ada gedung atau zona/),
        ).toBeVisible();
    });

    test('an outline can be changed, and nothing is lost by accident', async ({
        page,
    }) => {
        await openGww(page);
        await page.getByRole('button', { name: 'Ubah' }).click();
        const corner = point(page).first();
        await expect(corner).toBeVisible();

        const before = (await corner.boundingBox())!;
        await corner.hover();
        await page.mouse.down();
        await page.mouse.move(before.x + 30, before.y - 30, { steps: 5 });
        await page.mouse.up();
        const reset = page.getByRole('button', {
            name: 'Kembalikan garis semula',
        });
        await expect(reset).toBeEnabled();
        await reset.click();
        await expect(reset).toBeDisabled();
        const after = (await corner.boundingBox())!;
        expect(Math.round(after.x)).toBe(Math.round(before.x));

        await page.getByLabel('Jumlah lantai').fill('7');
        const questions: string[] = [];
        page.on('dialog', (dialog) => {
            questions.push(dialog.message());
            void (questions.length < 3 ? dialog.dismiss() : dialog.accept());
        });
        await page.getByRole('link', { name: 'Beranda' }).click();
        await expect(page.getByLabel('Jumlah lantai')).toHaveValue('7');
        await page.getByRole('button', { name: 'Batal' }).click();
        await expect(page.getByLabel('Jumlah lantai')).toHaveValue('7');
        await page.getByRole('button', { name: 'Batal' }).click();

        await expect(gwwTitle(page)).toBeFocused();
        await expect(page.getByText('7', { exact: true })).toBeHidden();
        expect(questions).toHaveLength(3);
    });

    test('an outline can be typed, without a mouse', async ({ page }) => {
        await openGww(page);
        await page.getByRole('button', { name: 'Ubah' }).focus();
        await page.keyboard.press('Enter');
        await page
            .getByRole('group', { name: 'Garis batas' })
            .getByText('Tulis koordinat (GeoJSON)')
            .focus();
        await page.keyboard.press('Enter');

        const text = page.getByLabel('Koordinat garis batas');
        const original = await text.inputValue();
        const ring = (east: number) => [
            [106.7285 + east, -6.5615],
            [106.7295 + east, -6.5615],
            [106.7295 + east, -6.5605],
            [106.7285 + east, -6.5615],
        ];

        // Latitude and longitude the wrong way around.
        await text.fill(
            JSON.stringify({
                type: 'Polygon',
                coordinates: [ring(0).map(([x, y]) => [y, x])],
            }),
        );
        await page.keyboard.press('Tab');
        await expect(
            page.getByText('Lintang dan bujur tertukar.'),
        ).toBeVisible();

        // An outline in the shape of an hourglass.
        await text.fill(
            JSON.stringify({
                type: 'Polygon',
                coordinates: [
                    [
                        [106.7285, -6.5615],
                        [106.7295, -6.5605],
                        [106.7295, -6.5615],
                        [106.7285, -6.5605],
                        [106.7285, -6.5615],
                    ],
                ],
            }),
        );
        await page.getByRole('button', { name: 'Simpan' }).focus();
        await page.keyboard.press('Enter');
        await expect(page.getByText(/memotong dirinya sendiri/)).toBeVisible();
        await expect(page.getByText('Garis bersilangan di sini')).toBeVisible();

        await text.fill(original);
        await page.keyboard.press('Tab');
        await expect(page.getByText(/memotong dirinya sendiri/)).toBeHidden();
        await page.getByRole('button', { name: 'Simpan' }).click();
        await expect(page.getByText('Gedung disimpan')).toBeVisible();
    });

    test('leaving the coordinates moves nothing, and mistakes are explained', async ({
        page,
    }) => {
        await openGww(page);
        await page.getByRole('button', { name: 'Ubah' }).click();
        await page.getByText('Tulis koordinat (GeoJSON)').click();
        const text = page.getByLabel('Koordinat garis batas');
        const original = await text.inputValue();
        const mistake = page.getByText(/^Teks ini bukan JSON yang lengkap/);
        const reset = page.getByRole('button', {
            name: 'Kembalikan garis semula',
        });
        await expect(reset).toBeDisabled();

        await text.fill(original.slice(0, -1));
        await page.keyboard.press('Tab');
        await expect(mistake).toBeVisible();
        await expect(text).not.toBeFocused();
        // Once more for screen readers, after the next field.
        await expect(
            page
                .getByRole('group', { name: 'Garis batas' })
                .locator('[aria-live="polite"]'),
        ).toHaveText(/^Koordinat garis batas: Teks ini bukan JSON/);

        // Correct again, the message goes away while typing.
        await text.fill(moved(original));
        await expect(mistake).toBeHidden();
        await expect(reset).toBeEnabled();

        const save = page.getByRole('button', { name: 'Simpan' });
        const before = await save.boundingBox();
        await text.blur();
        expect(await save.boundingBox()).toEqual(before);
        await save.click();
        await expect(page.getByText('Gedung disimpan')).toBeVisible();
    });

    test('changes by someone else are never overwritten', async ({
        page,
        context,
    }) => {
        await openGww(page);
        await page.getByRole('button', { name: 'Ubah' }).click();
        await page.getByLabel('Nama lain').fill('Dari orang pertama');

        const other = await context.newPage();
        await other.goto(page.url());
        await other.getByRole('button', { name: 'Ubah' }).click();
        await other.getByLabel('Nama lain').fill('Dari orang kedua');
        await other.getByRole('button', { name: 'Simpan' }).click();
        await expect(other.getByText('Gedung disimpan')).toBeVisible();

        await page.getByRole('button', { name: 'Simpan' }).click();
        await expect(
            page.getByText('Orang lain baru saja mengubah data ini'),
        ).toBeVisible();
        await page.getByRole('button', { name: 'Muat data terbaru' }).click();
        await expect(page.getByLabel('Nama lain')).toHaveValue(
            'Dari orang kedua',
        );
        await page.getByLabel('Nama lain').fill('Sudah digabung');
        await page.getByRole('button', { name: 'Simpan' }).click();
        await expect(page.getByText('Sudah digabung')).toBeVisible();
    });
});
