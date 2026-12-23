import { expect, focusRing, test } from './app';

type Nested = number | Nested[];

/** Makes an outline 10% larger, seen from its first corner. */
function larger(geojson: string): string {
    const shape = JSON.parse(geojson) as { coordinates: Nested };
    let corner: number[] | undefined;

    const grow = (value: Nested): Nested => {
        if (!Array.isArray(value)) {
            return value;
        }
        if (typeof value[0] !== 'number') {
            return value.map(grow);
        }
        const point = value as number[];
        corner ??= point;
        const [x, y] = corner;

        return [x + (point[0] - x) * 1.1, y + (point[1] - y) * 1.1];
    };

    return JSON.stringify({ ...shape, coordinates: grow(shape.coordinates) });
}

test.describe('as an admin', () => {
    test.use({ person: 'admin' });

    test('a corrected zone leaves the list and shows up in the change log', async ({
        page,
    }) => {
        await page.goto('/dashboard');
        const zone = page.getByRole('link', { name: /^AHN Rektorat/ });
        await zone.click();
        await page.getByRole('button', { name: 'Ubah' }).click();
        await page.getByText('Tulis koordinat (GeoJSON)').click();
        const outline = page.getByLabel('Koordinat garis batas');
        await outline.fill(larger(await outline.inputValue()));
        await page.getByRole('button', { name: 'Simpan' }).click();
        await expect(page.getByText('Zona AHN disimpan')).toBeVisible();

        await page.getByRole('link', { name: 'Beranda' }).click();
        await expect(
            page.getByRole('heading', { name: '3 zona masih perkiraan' }),
        ).toBeVisible();
        await expect(zone).toBeHidden();

        await page.getByRole('link', { name: 'Riwayat perubahan' }).click();
        await page.getByLabel('Jenis data').selectOption('Zona');
        await page.getByLabel('Diubah oleh').selectOption('Admin Contoh');
        await page.getByRole('button', { name: 'Cari' }).click();
        await expect(page).toHaveURL(/\/change-log\?kind=zone&person=\d+$/);

        const change = page.getByRole('row').nth(1);
        await expect(change).toContainText(/Zona AHN Rektorat.*Diubah/);
        await expect(change).toContainText(
            /Luas di peta: dari [\d.]+ m² menjadi [\d.]+ m²/,
        );
        await expect(change).toContainText('Garis batas: digambar ulang');
    });

    test.describe('on a phone', () => {
        test.use({
            viewport: { width: 360, height: 740 },
            hasTouch: true,
            isMobile: true,
        });

        for (const path of ['/dashboard', '/change-log', '/users']) {
            test(`nothing sticks out of ${path}`, async ({ page }) => {
                await page.goto(path);
                await expect(page.getByRole('heading').first()).toBeVisible();
                const tooWide = await page.evaluate(
                    () =>
                        document.documentElement.scrollWidth >
                        document.documentElement.clientWidth,
                );
                expect(tooWide).toBe(false);
            });
        }

        test('the buttons for each person show their whole focus ring', async ({
            page,
        }) => {
            await page.goto('/users');
            const buttons = page.getByRole('table').getByRole('button');
            const count = await buttons.count();
            expect(count).toBeGreaterThan(8);

            await buttons.first().focus();
            for (let index = 1; index < count; index++) {
                await page.keyboard.press('Tab');
                await expect(buttons.nth(index)).toBeFocused();
                expect(await focusRing(page)).toEqual({
                    shown: true,
                    cutOff: 0,
                });
            }
        });
    });
});
