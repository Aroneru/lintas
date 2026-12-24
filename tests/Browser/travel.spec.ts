import type { Page } from '@playwright/test';
import { expect, test } from './app';

/** The number in the table for a trip, such as from FEM to Cilibende. */
async function cell(page: Page, from: string, to: string) {
    const zone = async (name: string) =>
        page
            .getByLabel('Dari', { exact: true })
            .locator('option', { hasText: new RegExp(`^${name}(,|$)`) })
            .getAttribute('value');

    return page
        .getByRole('grid')
        .locator(`a[href$="/travel/${await zone(from)}/${await zone(to)}"]`);
}

/** Whether people can see all of what has the focus, also below fixed headers. */
const focusInSight = (page: Page) =>
    page.evaluate(() => {
        const { left, right, top, bottom } =
            document.activeElement!.getBoundingClientRect();
        const corners = [
            [left + 2, top + 2],
            [right - 2, top + 2],
            [left + 2, bottom - 2],
            [right - 2, bottom - 2],
        ];

        return corners.every(([x, y]) =>
            document.activeElement!.contains(document.elementFromPoint(x, y)),
        );
    });

test.describe('travel times', () => {
    test.use({ person: 'mahasiswa' });

    test('lead from the menu to all minutes, and from there to one trip', async ({
        page,
    }) => {
        await page.goto('/dashboard');
        await page
            .getByRole('navigation', { name: 'Menu utama' })
            .getByRole('link', { name: 'Waktu tempuh' })
            .click();
        await expect(
            page.getByRole('heading', { level: 1, name: 'Waktu tempuh' }),
        ).toBeFocused();

        const trip = await cell(page, 'FEM', 'Cilibende');
        await expect(trip).toHaveAccessibleName(
            /^\d+ menit, naik ojol, dihitung dari peta$/,
        );
        const minutes = await trip.innerText();
        await trip.click();

        await expect(
            page.getByRole('heading', { level: 1, name: 'FEM ke Cilibende' }),
        ).toBeFocused();
        const normal = page.getByRole('region', { name: 'Di luar jam sibuk' });
        await expect(normal).toContainText(`${minutes} menit`);
        const steps = await normal.getByRole('listitem').allInnerTexts();
        const sum = steps
            .map((step) => Number(/(\d+) menit$/.exec(step)![1]))
            .reduce((total, part) => total + part, 0);
        expect(sum).toBe(Number(minutes));

        await page.getByRole('link', { name: 'Arah sebaliknya' }).click();
        await expect(
            page.getByRole('heading', { level: 1, name: 'Cilibende ke FEM' }),
        ).toBeVisible();
        await expect(page.getByLabel('Dari', { exact: true })).toHaveValue(
            /\/travel\/(\d+)\//.exec(page.url())![1],
        );
    });

    test('for peak hours show at once, and stay after coming back', async ({
        page,
    }) => {
        await page.goto('/travel');
        const trip = await cell(page, 'FEM', 'Cilibende');
        const minutes = async () => Number(await trip.innerText());
        const before = await minutes();
        const requests: string[] = [];
        page.on('request', (request) => {
            if (['document', 'fetch', 'xhr'].includes(request.resourceType())) {
                requests.push(request.url());
            }
        });

        const peak = page.getByRole('link', { name: 'Di jam sibuk' });
        await peak.click();
        await expect(page).toHaveURL('/travel?peak=1');
        await expect(peak).toHaveAttribute('aria-current', 'true');
        const after = await minutes();
        expect(after).toBeGreaterThan(before);
        expect(requests).toEqual([]);

        await trip.click();
        await expect(page).toHaveURL(/\/travel\/\d+\/\d+$/);
        await page.goBack();
        await expect(page).toHaveURL('/travel?peak=1');
        expect(await minutes()).toBe(after);
        await page.reload();
        expect(await minutes()).toBe(after);
    });

    test('can be read with the keyboard', async ({ page }) => {
        await page.setViewportSize({ width: 800, height: 700 });
        await page.goto('/travel');
        const table = page.getByRole('grid');
        const links = table.getByRole('link');
        const columns = await table
            .getByRole('row', { name: /^FEM / })
            .getByRole('gridcell')
            .count();
        const at = (row: number, column: number) =>
            expect(links.nth(row * columns + column)).toBeFocused();
        const press = async (...keys: string[]) => {
            for (const key of keys) {
                await page.keyboard.press(key);
                expect(await focusInSight(page), key).toBe(true);
            }
        };

        await links.first().focus();
        await press('ArrowRight', 'ArrowDown', 'ArrowDown');
        await at(2, 1);
        await press('End');
        await at(2, columns - 1);
        await press('Control+End');
        await at(columns - 1, columns - 1);
        await press('ArrowUp', 'ArrowLeft');
        await at(columns - 2, columns - 2);
        await press('Home');
        await at(columns - 2, 0);
        await press('Control+Home');
        await at(0, 0);
        // At the edge the key does what it always does: scroll the page.
        await press('ArrowUp', 'ArrowLeft');
        await at(0, 0);

        // One stop for the whole table, and back to the same cell.
        await press('ArrowDown', 'ArrowRight', 'ArrowRight');
        await page.keyboard.press('Tab');
        await expect(table.locator(':focus')).toHaveCount(0);
        await page.keyboard.press('Shift+Tab');
        await at(1, 2);

        await page.keyboard.press('Enter');
        await expect(page).toHaveURL(/\/travel\/\d+\/\d+$/);
    });

    test('keep their names in sight on a phone', async ({ page }) => {
        await page.setViewportSize({ width: 360, height: 740 });
        await page.goto('/travel');
        const table = page.getByRole('grid');
        const trip = await cell(page, 'SKHB', 'Baranangsiang');

        await table.scrollIntoViewIfNeeded();
        await trip.scrollIntoViewIfNeeded();
        await expect(trip).toBeInViewport({ ratio: 1 });
        for (const role of ['rowheader', 'columnheader'] as const) {
            await expect(
                table.getByRole(role, {
                    name: role === 'rowheader' ? 'SKHB' : 'Baranangsiang',
                }),
            ).toBeInViewport({ ratio: 1 });
        }
        expect(
            await page.evaluate(() => document.documentElement.scrollWidth),
        ).toBe(360);
    });

    test('open from a form, also when nobody can get there', async ({
        page,
    }) => {
        await page.goto('/travel');
        await page
            .getByLabel('Dari', { exact: true })
            .selectOption('Cilibende');
        await page
            .getByLabel('Ke', { exact: true })
            .selectOption('Gunung Gede');
        await page.getByRole('button', { name: 'Lihat waktunya' }).click();
        await expect(
            page.getByRole('heading', {
                level: 1,
                name: 'Cilibende ke Gunung Gede',
            }),
        ).toBeVisible();
        await expect(
            page
                .getByRole('table', { name: 'Semua cara' })
                .getByRole('rowheader'),
        ).toHaveText(['Jalan kaki', 'Ojol', 'Mobil', 'Angkot', 'Bus kampus']);

        await page.getByLabel('Ke', { exact: true }).selectOption('Sukabumi');
        await page.getByRole('button', { name: 'Lihat waktunya' }).click();
        await expect(
            page.getByText(/^Cilibende dan Sukabumi terlalu jauh/),
        ).toBeVisible();
        await expect(page.getByRole('table')).toHaveCount(0);
    });
});
