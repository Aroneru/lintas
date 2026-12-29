import type { Locator, Page } from '@playwright/test';
import { expect, test } from './app';

const mapOn = (page: Page) =>
    page.getByRole('application', { name: 'Peta perpindahan yang bermasalah' });

/** A row of the list, which stands for one line on the map. */
const rowOf = (page: Page, places: string) =>
    page.getByRole('link', { name: new RegExp(`${places} \\d`) });

/** Clicks on a line itself, at a third of its way. */
async function clickOn(page: Page, line: Locator) {
    const point = await line.evaluate((it) => {
        const path = it as SVGPathElement;
        const { x, y } = path.getPointAtLength(path.getTotalLength() / 3);
        const at = new DOMPoint(x, y).matrixTransform(path.getScreenCTM()!);

        return { x: at.x, y: at.y };
    });
    await page.mouse.click(point.x, point.y);
}

test.use({ person: 'penjadwal' });

test('each pair of places opens in the list, and the map moves there', async ({
    page,
}) => {
    await page.goto('/schedules/1');
    await page
        .getByRole('navigation', { name: 'Bagian jadwal' })
        .getByRole('link', { name: 'Peta' })
        .click();
    await expect(page).toHaveURL('/schedules/1/moves');
    await expect(page.getByRole('heading', { level: 2 })).toHaveText(
        '19 perpindahan bermasalah',
    );

    const chosen = mapOn(page).locator('.move-line.move-chosen');
    await expect(mapOn(page).locator('.move-line')).toHaveCount(10);
    await expect(chosen).toHaveCount(0);

    const first = rowOf(page, 'Gunung Gede – Baranangsiang');
    await expect(first).toHaveAttribute('aria-expanded', 'false');
    await first.press('Enter');
    await expect(page).toHaveURL(/\?between=c\d+-c\d+$/);
    // Nobody who uses the keyboard has to start again at the top.
    await expect(first).toBeFocused();
    await expect(first).toHaveAttribute('aria-expanded', 'true');
    await expect(page.getByRole('heading', { level: 4 })).toHaveCount(4);
    await expect(chosen).toHaveCount(1);

    // Only one is open at a time.
    const second = rowOf(page, 'Dramaga – Sukabumi');
    await second.press('Enter');
    await expect(second).toHaveAttribute('aria-expanded', 'true');
    await expect(first).toHaveAttribute('aria-expanded', 'false');
    await expect(page.getByRole('heading', { level: 3 })).toHaveText([
        'Dua kota dalam sehari',
    ]);

    await page.goBack();
    await expect(first).toHaveAttribute('aria-expanded', 'true');
    await first.press('Enter');
    await expect(page).toHaveURL('/schedules/1/moves');
    await expect(first).toHaveAttribute('aria-expanded', 'false');
    await expect(chosen).toHaveCount(0);
});

test('a line or its number on the map opens its row', async ({ page }) => {
    await page.goto('/schedules/1/moves');
    const map = mapOn(page);
    const open = page.getByRole('link', { expanded: true });
    await expect(map.locator('.move-line')).toHaveCount(10);

    // Far away there isn't room for all of them.
    const number = map.locator('.move-count').first();
    const count = await number.textContent();
    await number.click();
    await expect(open).toHaveText(new RegExp(`^${count} `));
    await expect(open).toBeInViewport();

    // The map moved to that line, so another one can be out of sight.
    await page.getByRole('button', { name: 'Semua garis' }).click();
    const row = rowOf(page, 'Dramaga – Baranangsiang');
    const key = await row.evaluate((it) => it.closest('li')!.id);
    const lines = map.locator('path.move-hit');
    const keys = await page
        .getByRole('listitem')
        .evaluateAll((items) => items.map(({ id }) => id).filter(Boolean));
    // The worst line is drawn last, on top of the others.
    await clickOn(page, lines.nth(keys.length - 1 - keys.indexOf(key)));
    await expect(row).toHaveAttribute('aria-expanded', 'true');
    await expect(row).toBeInViewport();
});

test.describe('when the code of the map cannot load', () => {
    test.use({ expectedError: /ERR_FAILED/ });

    test('a drawing of the lines and the list stay', async ({ page }) => {
        await page.route(/\/moves-map-[\w-]+\.js$/, (route) => route.abort());
        await page.goto('/schedules/1/moves');

        await expect(
            page.getByText(
                'Peta tidak bisa dimuat. Semua perpindahan tetap ada di daftar.',
            ),
        ).toBeVisible();
        const drawing = page.locator('main img[src^="data:image/svg+xml"]');
        await expect(drawing).toBeVisible();
        // A picture that a browser can't read has no size.
        expect(
            await drawing.evaluate(
                (it) => (it as HTMLImageElement).naturalWidth,
            ),
        ).toBeGreaterThan(600);

        await rowOf(page, 'Gunung Gede – Baranangsiang').press('Enter');
        await expect(page.getByRole('heading', { level: 4 })).toHaveCount(4);
    });
});

test.describe('on a phone', () => {
    test.use({
        viewport: { width: 360, height: 740 },
        hasTouch: true,
        isMobile: true,
    });

    test('the map is one tap away from the problems of a line', async ({
        page,
    }) => {
        await page.goto('/schedules/1/moves');
        await expect(mapOn(page).locator('.move-line')).toHaveCount(10);

        await rowOf(page, 'Cilibende – Sukabumi').tap();
        await expect(mapOn(page)).not.toBeInViewport();
        await page.getByRole('button', { name: 'Lihat di peta' }).tap();
        await expect(mapOn(page)).toBeInViewport({ ratio: 1 });
        await expect(
            mapOn(page).locator('.move-chosen .move-count'),
        ).toBeInViewport();
    });

    test('nothing sticks out', async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 640 });
        await page.goto('/schedules/1/moves');
        await rowOf(page, 'Dramaga – Cilibende').tap();
        await expect(page.getByRole('heading', { level: 4 })).toHaveCount(2);

        expect(
            await page.evaluate(() => document.documentElement.scrollWidth),
        ).toBe(320);
    });
});
