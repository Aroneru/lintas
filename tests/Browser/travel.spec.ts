import type { Locator, Page } from '@playwright/test';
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

/** Opens the page of one trip, such as from FEM to Cilibende. */
async function openTrip(page: Page, from: string, to: string) {
    await page.goto('/travel');
    await page.goto(
        (await (await cell(page, from, to)).getAttribute('href')) as string,
    );
    await expect(
        page.getByRole('heading', { level: 1, name: `${from} ke ${to}` }),
    ).toBeVisible();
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
        await expect(
            page.getByRole('link', { name: 'Pengaturan waktu tempuh' }),
        ).toHaveCount(0);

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

    test('show their route in words and on the map', async ({ page }) => {
        await openTrip(page, 'FEM', 'Cilibende');
        const route = page.getByRole('region', { name: 'Rute di peta' });
        const steps = route.getByRole('listitem');
        await expect(steps).toHaveCount(3);
        await expect(steps.first()).toContainText(
            /^Jalan \d+ m ke Shelter Grab FEM/,
        );
        await expect(steps.nth(1)).toContainText(
            /^Berkendara 1\d(,\d)? km ke /,
        );
        await expect(steps.last()).toContainText(/^Jalan \d+ m ke Cilibende/);

        const map = route.getByRole('application', {
            name: 'Peta rute dari FEM ke Cilibende',
        });
        await map.scrollIntoViewIfNeeded();
        const names = map.locator('.map-label:visible');
        await expect(names).toHaveText(['FEM', 'Cilibende']);
        await expect(map.locator('.route-by-walk')).toHaveCount(2);
        await expect(map.locator('.route-by-ride')).toHaveCount(1);

        // Next to 13 km, the walk to the shelter is too short to see.
        const button = steps
            .first()
            .getByRole('button', { name: /^Lihat di peta/ });
        await button.focus();
        await page.keyboard.press('Enter');
        await expect(names.filter({ hasText: 'Shelter' })).toBeInViewport();
        await expect(button).toBeFocused();

        await route.getByRole('button', { name: 'Seluruh rute' }).click();
        await expect(names).toHaveText(['FEM', 'Cilibende']);
    });

    test('show two routes where people can also walk', async ({ page }) => {
        await openTrip(page, 'Cilibende', 'Gunung Gede');
        const route = page.getByRole('region', { name: 'Rute di peta' });
        const walk = route.getByRole('button', { name: /^Jalan kaki, \d+ m$/ });
        const ride = route.getByRole('button', { name: /^Naik kendaraan, / });

        // The one that decides about the time between two classes comes first.
        await expect(walk).toHaveAttribute('aria-pressed', 'true');
        await expect(route.getByRole('listitem')).toHaveCount(1);
        await route.getByRole('application').scrollIntoViewIfNeeded();
        await expect(route.locator('.route-by-walk')).toHaveCount(1);

        await ride.click();
        await expect(ride).toHaveAttribute('aria-pressed', 'true');
        await expect(walk).toHaveAttribute('aria-pressed', 'false');
        await expect(route.getByRole('listitem')).toHaveCount(3);
        await expect(route.locator('.route-by-ride')).toHaveCount(1);
    });
});

test.describe('the route on a phone', () => {
    test.use({
        person: 'mahasiswa',
        viewport: { width: 360, height: 740 },
        hasTouch: true,
        isMobile: true,
    });

    test('only loads the map for people who come near it', async ({ page }) => {
        const scripts: string[] = [];
        page.on('request', (request) => scripts.push(request.url()));
        const loaded = () => scripts.some((url) => /route-map-/.test(url));

        await openTrip(page, 'FEM', 'Cilibende');
        await page.waitForLoadState('networkidle');
        expect(loaded()).toBe(false);

        const map = page.getByRole('application');
        await map.scrollIntoViewIfNeeded();
        await expect(map.locator('.route-by-ride')).toHaveCount(1);
        expect(loaded()).toBe(true);
    });

    test('moves with two fingers, and leaves one finger to the page', async ({
        page,
    }) => {
        await openTrip(page, 'FEM', 'Cilibende');
        const map = page.getByRole('application');
        await map.scrollIntoViewIfNeeded();
        await expect(map.locator('.route-by-ride')).toHaveCount(1);
        const devtools = await page.context().newCDPSession(page);

        /** Moves up from the middle, and gives how far the page and the map went. */
        const drag = async (fingers: number) => {
            const places = () =>
                map.evaluate((element) => {
                    const top = element.getBoundingClientRect().top;
                    const name = element.querySelector('.route-end .plate')!;

                    return [scrollY, name.getBoundingClientRect().top - top];
                });
            await map.evaluate((element) =>
                element.scrollIntoView({ block: 'center' }),
            );
            const { x, y, height } = (await map.boundingBox())!;
            const touchPoints = (up: number) =>
                Array.from({ length: fingers }, (_, finger) => ({
                    x: x + 110 + finger * 110,
                    y: y + height / 2 - up,
                }));
            const [page0, name0] = await places();

            await devtools.send('Input.dispatchTouchEvent', {
                type: 'touchStart',
                touchPoints: touchPoints(0),
            });
            for (let up = 10; up <= 100; up += 10) {
                await devtools.send('Input.dispatchTouchEvent', {
                    type: 'touchMove',
                    touchPoints: touchPoints(up),
                });
            }
            await devtools.send('Input.dispatchTouchEvent', {
                type: 'touchEnd',
                touchPoints: [],
            });

            return {
                page: async () => (await places())[0] - page0,
                map: async () => name0 - (await places())[1],
            };
        };

        const two = await drag(2);
        await expect.poll(two.map).toBeGreaterThan(50);
        expect(await two.page()).toBe(0);

        // Last, as the page glides on for a moment.
        const one = await drag(1);
        await expect.poll(one.page).toBeGreaterThan(50);
        expect(await one.map()).toBe(0);
        await expect(
            page.getByText('Geser peta dengan dua jari.'),
        ).toBeVisible();
    });
});

test.describe('times that people enter', () => {
    test.use({ person: 'penjadwal' });

    test('can be added, changed and removed with the keyboard', async ({
        page,
    }) => {
        await openTrip(page, 'Taman Kencana', 'Baranangsiang');
        const ojol = page
            .getByRole('table', { name: 'Semua cara' })
            .getByRole('row', { name: /^Ojol/ });
        const calculated = await ojol.innerText();
        expect(calculated).toContain('dihitung dari peta');
        const dialog = page.getByRole('dialog');
        const open = async (name: string | RegExp, inside: Locator) => {
            await inside.getByRole('button', { name }).focus();
            await page.keyboard.press('Enter');
            await expect(dialog).toBeVisible();
        };

        const background = page.locator('.leaflet-map-pane');
        await page.getByRole('application').scrollIntoViewIfNeeded();
        await background.evaluate((element) => (element.id = 'first'));

        const runs = page.getByRole('region', { name: 'Pengukuran' });
        await open('Catat pengukuran', runs);
        await expect(dialog.getByLabel('Cara')).toBeFocused();
        await dialog.getByLabel('Cara').selectOption('Ojol');
        await dialog.getByLabel('Berangkat').fill('2026-12-17T10:00');
        await dialog.getByLabel('Lama perjalanan').focus();
        await page.keyboard.type('33');
        await page.keyboard.press('Tab');
        await page.keyboard.type('Hujan deras');
        await page.keyboard.press('Enter');
        await expect(dialog).toBeHidden();
        await expect(page.getByText('Pengukuran disimpan')).toBeVisible();
        const run = runs.getByRole('row', { name: /^17 Des 2026, 10.00/ });
        await expect(run).toContainText(/Ojol.*33 menit.*Hujan deras/s);
        await expect(run).toContainText('Penjadwal Contoh');
        await expect(ojol).toContainText('33 menit, diukur');
        // Still the same map, and not a new one that starts again.
        await expect(background).toHaveId('first');

        const times = page.getByRole('region', {
            name: 'Waktu yang ditetapkan',
        });
        await open('Tetapkan waktu', times);
        await dialog.getByLabel('Cara').selectOption('Ojol');
        await dialog.getByLabel('Lama perjalanan').focus();
        await page.keyboard.type('25');
        // Nobody can go on without a reason.
        await page.keyboard.press('Enter');
        await expect(dialog.getByLabel('Alasan')).toBeFocused();
        await page.keyboard.type('Jalan baru dibuka');
        await page.keyboard.press('Enter');
        await expect(dialog).toBeHidden();
        const time = times.getByRole('row', { name: /^Ojol/ });
        await expect(time).toContainText('Jalan baru dibuka');
        await expect(time).toContainText('Penjadwal Contoh');
        // Set by hand counts before measured.
        await expect(ojol).toContainText('25 menit, ditetapkan penjadwal');

        await open(/^Ubah/, time);
        await expect(dialog.getByLabel('Lama perjalanan')).toBeFocused();
        await expect(dialog.getByLabel('Alasan')).toHaveValue(
            'Jalan baru dibuka',
        );
        await page.keyboard.press('Control+A');
        await page.keyboard.type('24');
        await page.keyboard.press('Enter');
        await expect(dialog).toBeHidden();
        await expect(ojol).toContainText('24 menit, ditetapkan penjadwal');

        await open(/^Hapus/, time);
        await expect(
            dialog.getByRole('button', { name: 'Batal' }),
        ).toBeFocused();
        await page.keyboard.press('Tab');
        await page.keyboard.press('Enter');
        await expect(dialog).toBeHidden();
        await expect(time).toHaveCount(0);
        await expect(ojol).toContainText('33 menit, diukur');

        await open(/^Hapus/, run);
        await page.keyboard.press('Tab');
        await page.keyboard.press('Enter');
        await expect(run).toHaveCount(0);
        expect(await ojol.innerText()).toBe(calculated);
        // The button that opened the dialog is gone, so go on at the top.
        await expect(page.getByRole('heading', { level: 1 })).toBeFocused();
    });

    test('never overwrite what someone else just entered', async ({
        page,
        context,
    }) => {
        await openTrip(page, 'Taman Kencana', 'Cilibende');
        const other = await context.newPage();
        await other.goto(page.url());

        for (const [someone, minutes] of [
            [other, '12'],
            [page, '14'],
        ] as const) {
            await someone
                .getByRole('button', { name: 'Tetapkan waktu' })
                .click();
            const dialog = someone.getByRole('dialog');
            await dialog.getByLabel('Cara').selectOption('Mobil');
            await dialog.getByLabel('Lama perjalanan').fill(minutes);
            await dialog.getByLabel('Alasan').fill('Contoh');
            await dialog.getByRole('button', { name: 'Simpan' }).click();
            await expect(
                someone === other
                    ? other.getByRole('row', { name: /^Mobil.*Contoh/ })
                    : dialog.getByRole('alert'),
            ).toBeVisible();
        }

        const dialog = page.getByRole('dialog');
        await expect(dialog.getByRole('alert')).toContainText(
            'Orang lain baru saja mengubah data ini',
        );
        await dialog.getByRole('button', { name: 'Muat data terbaru' }).click();
        await expect(dialog).toBeHidden();
        const time = page
            .getByRole('region', { name: 'Waktu yang ditetapkan' })
            .getByRole('row', { name: /^Mobil/ });
        await expect(time).toContainText('12 menit');

        await time.getByRole('button', { name: /^Hapus/ }).click();
        await dialog.getByRole('button', { name: 'Hapus waktu' }).click();
        await expect(time).toHaveCount(0);

        // The other person still sees it, and can't delete it again.
        await other.getByRole('button', { name: /^Hapus/ }).click();
        await other.getByRole('button', { name: 'Hapus waktu' }).click();
        await expect(
            other.getByRole('dialog').getByRole('alert'),
        ).toContainText('Data ini sudah dihapus orang lain.');
        await other.getByRole('button', { name: 'Muat data terbaru' }).click();
        await expect(other.getByRole('button', { name: /^Hapus/ })).toHaveCount(
            0,
        );
    });
});

test.describe('the settings of travel times', () => {
    test.use({ person: 'penjadwal' });

    test('change all minutes at once', async ({ page }) => {
        await page.goto('/travel');
        const trip = await cell(page, 'FEM', 'Cilibende');
        const minutes = Number(await trip.innerText());
        const buffer = page.getByLabel('Cadangan antarkampus');

        for (const [now, next, result] of [
            ['5', '15', minutes + 10],
            ['15', '5', minutes],
        ] as const) {
            await page
                .getByRole('link', { name: 'Pengaturan waktu tempuh' })
                .click();
            await expect(
                page.getByRole('heading', {
                    level: 1,
                    name: 'Pengaturan waktu tempuh',
                }),
            ).toBeFocused();
            await expect(buffer).toHaveValue(now);
            await buffer.fill(next);
            await buffer.press('Enter');
            await expect(page.getByText('Pengaturan disimpan')).toBeVisible();
            await expect(trip).toHaveText(String(result));
        }
    });

    test('have as many peak hours as someone needs', async ({ page }) => {
        await page.goto('/travel/settings');
        const hours = page.getByRole('group', { name: /^Jam sibuk \d$/ });
        const fill = async (place: number, from: string, until: string) => {
            await hours.nth(place).getByLabel('Mulai').fill(from);
            await hours.nth(place).getByLabel('Selesai').fill(until);
        };
        const save = page.getByRole('button', { name: 'Simpan' });
        const add = page.getByRole('button', { name: 'Tambah jam sibuk' });
        const order = page.getByText('Jam selesai harus setelah jam mulai.');
        await expect(hours).toHaveCount(2);

        await add.press('Enter');
        await expect(hours.nth(2).getByLabel('Mulai')).toBeFocused();
        await fill(2, '13:00', '11:30');
        await save.click();
        const wrong = hours.nth(2).getByLabel('Selesai');
        await expect(wrong).toBeFocused();
        await expect(wrong).toHaveAccessibleDescription(
            'Jam selesai harus setelah jam mulai.',
        );

        // The others move up, and the message doesn't stay with a number.
        await page
            .getByRole('button', { name: 'Hapus Jam sibuk 1', exact: true })
            .press('Enter');
        await expect(hours).toHaveCount(2);
        await expect(hours.nth(1).getByLabel('Mulai')).toHaveValue('13:00');
        await expect(order).toHaveCount(0);
        await expect(add).toBeFocused();

        const questions: string[] = [];
        page.once('dialog', (dialog) => {
            questions.push(dialog.message());
            void dialog.dismiss();
        });
        await page.getByRole('link', { name: 'Batal' }).click();
        expect(questions).toHaveLength(1);

        await fill(1, '11:30', '13:00');
        await save.click();
        await expect(
            page.getByText(
                'Jam sibuk: Senin sampai Jumat, 11.30–13.00 dan 15.30–18.30',
            ),
        ).toBeVisible();

        // Back to how it was, for the other tests.
        await page.goto('/travel/settings');
        await fill(0, '06:30', '08:30');
        await save.click();
        await expect(
            page.getByText(
                'Jam sibuk: Senin sampai Jumat, 06.30–08.30 dan 15.30–18.30',
            ),
        ).toBeVisible();
    });
});
