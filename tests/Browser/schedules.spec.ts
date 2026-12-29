import type { Locator, Page } from '@playwright/test';
import { expect, test } from './app';

const COLUMNS =
    'kode_mk,nama_mk,jenis,sks,semester,kelompok,peserta,dosen,hari,jam_mulai,jam_selesai,ruang,jenis_ruang,fasilitas,minggu';

/** Uploads a file with these rows, as someone who made it in Excel. */
async function upload(page: Page, name: string, rows: string[]) {
    await page.getByLabel('File jadwal').setInputFiles({
        name,
        mimeType: 'text/csv',
        buffer: Buffer.from([COLUMNS, ...rows].join('\n')),
    });
    await page.getByRole('button', { name: 'Periksa file' }).click();
}

/** Presses Tab until this has the focus, as someone without a mouse would. */
async function tabTo(page: Page, target: Locator) {
    for (let presses = 0; presses < 100; presses++) {
        if (await target.evaluate((it) => it === document.activeElement)) {
            return;
        }

        await page.keyboard.press('Tab');
    }

    throw new Error(`Tab never got to ${String(target)}`);
}

/** Such as 41, 20 and 61 from "kurang 41 menit. Jeda 20 menit, perlu 61". */
const minutes = async (reason: Locator) =>
    ((await reason.textContent()) ?? '').match(/\d+/g)!.map(Number);

test.describe('as a scheduler', () => {
    test.use({ person: 'penjadwal' });

    test('a schedule can be imported, after correcting its file', async ({
        page,
    }) => {
        const lecture =
            'UJI101,Uji Impor,kuliah,2,3,UJI A,40,Ani Contoh,Senin,08:00,,SIN-CLB-A1.01,,,';

        await page.goto('/schedules/import');
        await expect(page.getByLabel('Semester')).toHaveValue(/\d+/);
        await upload(page, 'Uji.csv', [
            lecture,
            'UJI101,,praktikum,1,3,UJI A P1,20,Budi Contoh,besok,13:00,,,,,',
        ]);

        // Focus goes to the answer, or a screen reader would say nothing.
        const result = page.getByRole('heading', {
            name: 'Hasil periksa Uji.csv',
        });
        await expect(result).toBeFocused();
        const mistake = page
            .getByRole('table', { name: 'Yang perlu diperbaiki' })
            .getByRole('row')
            .nth(1);
        await expect(mistake).toContainText('3');
        await expect(mistake).toContainText('hari');
        await expect(mistake).toContainText('Pilih salah satu: Senin, Selasa');
        await expect(page.getByRole('button', { name: /^Simpan/ })).toHaveCount(
            0,
        );

        await upload(page, 'Uji lagi.csv', [
            lecture,
            'UJI101,,praktikum,1,3,UJI A P1,20,Budi Contoh,Selasa,13:00,,,,,1-7',
        ]);
        await expect(
            page.getByText('2 kelas untuk semester Gasal 2026/2027.'),
        ).toBeVisible();
        await expect(page.getByText('1 kelas tanpa ruang')).toBeVisible();
        await page.getByText('2 kelompok', { exact: true }).click();
        await expect(
            page.getByText('UJI A P1, semester 3, bagian dari UJI A'),
        ).toBeVisible();
        await expect(
            page
                .getByRole('table', { name: 'Kelas di file ini' })
                .getByRole('row')
                .nth(2),
        ).toContainText('Selasa, 13.00–14.40minggu 1–7');

        const name = page.getByLabel('Nama jadwal');
        await expect(name).toHaveValue('Uji lagi');
        await name.fill('Uji impor');
        await page.getByRole('button', { name: 'Simpan 2 kelas' }).click();
        await expect(
            page.getByText('Jadwal Uji impor tersimpan'),
        ).toBeVisible();
        await expect(
            page.getByRole('heading', { name: 'Tidak ada masalah di 2 kelas' }),
        ).toBeVisible();
    });

    test('the keyboard alone leads from a file to every minute of a problem', async ({
        page,
    }) => {
        await page.goto('/schedules');
        await tabTo(page, page.getByRole('link', { name: 'Impor jadwal' }));
        await page.keyboard.press('Enter');
        await expect(page).toHaveURL('/schedules/import');

        // Choosing a file is up to the computer itself.
        await page.getByLabel('File jadwal').setInputFiles({
            name: 'Terlalu jauh.csv',
            mimeType: 'text/csv',
            buffer: Buffer.from(
                [
                    COLUMNS,
                    'UJI201,Uji Cilibende,kuliah,2,3,UJI B,30,Cici Contoh,Kamis,08:00,,SIN-CLB-C2.02,,,',
                    'UJI202,Uji Dramaga,kuliah,2,3,UJI B,30,Dodi Contoh,Kamis,10:00,,SIN-DRM-A1.04,,,',
                ].join('\n'),
            ),
        });
        await tabTo(page, page.getByRole('button', { name: 'Periksa file' }));
        await page.keyboard.press('Enter');
        await expect(
            page.getByRole('heading', {
                name: 'Hasil periksa Terlalu jauh.csv',
            }),
        ).toBeFocused();
        await tabTo(page, page.getByRole('button', { name: 'Simpan 2 kelas' }));
        await page.keyboard.press('Enter');

        await expect(
            page.getByRole('heading', { level: 1, name: 'Terlalu jauh' }),
        ).toBeFocused();
        const problems = page.getByRole('region', {
            name: '1 masalah di 2 kelas',
        });
        await expect(
            problems.getByRole('heading', { name: 'UJI B, semester 3' }),
        ).toBeVisible();
        const reason = problems
            .getByRole('paragraph')
            .filter({ hasText: /^Tidak mungkin, kurang/ });
        const [short, gap, need] = await minutes(reason);
        expect(gap).toBe(20);
        expect(short).toBe(need - gap);

        await tabTo(page, problems.getByText(`Mengapa ${need} menit?`));
        await page.keyboard.press('Enter');
        const steps = problems.getByRole('group').getByRole('listitem');
        await expect(steps.filter({ hasText: 'Naik ojol ke' })).toBeVisible();
        await expect(steps.last()).toHaveText(/^Waktu cadangan/);
        const parts = await steps.allTextContents();
        expect(
            parts
                .map((part) => Number(part.match(/(\d+) menit$/)![1]))
                .reduce((sum, part) => sum + part),
        ).toBe(need);

        await page.keyboard.press('Tab');
        await page.keyboard.press('Enter');
        await expect(
            page.getByRole('heading', {
                level: 1,
                name: 'Cilibende ke CCR',
            }),
        ).toBeFocused();

        await page.goBack();
        const button = page.getByRole('button', { name: 'Hapus', exact: true });
        const dialog = page.getByRole('dialog');
        await tabTo(page, button);
        await page.keyboard.press('Enter');
        await expect(dialog).toContainText('Hapus jadwal Terlalu jauh?');
        await page.keyboard.press('Escape');
        await expect(button).toBeFocused();
        await page.keyboard.press('Enter');
        await tabTo(page, dialog.getByRole('button', { name: 'Hapus jadwal' }));
        await page.keyboard.press('Enter');
        await expect(page).toHaveURL('/schedules');
        await expect(
            page.getByText('Jadwal Terlalu jauh dihapus'),
        ).toBeVisible();
        await expect(
            page.getByRole('rowheader', { name: 'Terlalu jauh' }),
        ).toHaveCount(0);
    });

    test('the problems of a schedule can be narrowed down', async ({
        page,
    }) => {
        await page.goto('/schedules/1');
        const kinds = page.getByRole('navigation', { name: 'Jenis masalah' });
        const kind = kinds.getByRole('link', { name: /^Dosen bentrok/ });
        const headings = page.getByRole('main').getByRole('heading');
        const [count] = await minutes(kind);

        await kind.press('Enter');
        await expect(page).toHaveURL(/\?kind=LECTURER_OVERLAP$/);
        // Nobody who uses the keyboard has to start again at the top.
        await expect(kind).toBeFocused();
        await expect(kind).toHaveAttribute('aria-current', 'true');
        await expect(headings.and(page.locator('h3'))).toHaveText([
            'Dosen bentrok',
        ]);
        await expect(headings.and(page.locator('h4'))).toHaveCount(count);

        // The kind stays, and what was typed too.
        const lecturer = await headings
            .and(page.locator('h4'))
            .first()
            .textContent();
        const search = page.getByLabel('Cari kelompok, dosen');
        await search.fill(lecturer!);
        await search.press('Enter');
        await expect(page).toHaveURL(/kind=LECTURER_OVERLAP/);
        await expect(headings.and(page.locator('h4'))).toHaveText([lecturer!]);
        await expect(search).toHaveValue(lecturer!);

        await search.fill('tidak ada yang bernama begini');
        await search.press('Enter');
        await expect(page.getByRole('status')).toContainText([
            /^Diperiksa/,
            'Tidak ada masalah yang cocok.',
        ]);

        await page
            .getByRole('link', { name: 'Tampilkan semua masalah' })
            .click();
        await expect(page).toHaveURL('/schedules/1');
        await expect(headings.and(page.locator('h3')).first()).toHaveText(
            'Waktu pindah kurang',
        );
        await expect(search).toHaveValue('');
    });

    test('the page follows a check until its result is there', async ({
        page,
    }) => {
        await page.goto('/schedules/1');
        const button = page.getByRole('button', { name: 'Periksa lagi' });
        const bar = page.getByRole('progressbar', {
            name: 'Kemajuan pemeriksaan',
        });
        const state = page.getByRole('status').first();
        const result = /^Diperiksa .+: \d+ masalah di 306 kelas\.\s*$/;
        await expect(state).toHaveText(result);

        // The test server is done before it answers. This is what the page gets
        // from a server that needs longer.
        const states = [
            { status: 'waiting', progress: 0, late: false },
            { status: 'running', progress: 60, late: false },
        ];
        let requests = 0;
        await page.route(/\/schedules\/1(\/audits)?$/, async (route) => {
            requests++;
            const response = await route.fetch();
            const answer = await response.json();
            const audit = states.shift() ?? answer.props.audit;
            await route.fulfill({
                response,
                json: { ...answer, props: { ...answer.props, audit } },
            });
        });

        const top = () =>
            page
                .getByRole('heading', { level: 2 })
                .evaluate((heading) => heading.getBoundingClientRect().top);
        const before = await top();

        await button.click();
        await expect(state).toHaveText(/Menunggu diperiksa$/);
        await expect(button).toBeDisabled();
        await expect(bar).toBeVisible();
        await expect(bar).not.toHaveAttribute('value');
        expect(await top()).toBe(before);

        await expect(state).toHaveText(/Sedang diperiksa$/);
        await expect(bar).toHaveAttribute('value', '60');

        await expect(state).toHaveText(result);
        await expect(bar).toHaveCount(0);
        await expect(button).toBeEnabled();
        expect(await top()).toBe(before);

        // From then on, the server has nothing more to say.
        expect(requests).toBe(3);
        await page.waitForTimeout(2500);
        expect(requests).toBe(3);
    });

    test.describe('on a phone', () => {
        test.use({
            viewport: { width: 360, height: 740 },
            hasTouch: true,
            isMobile: true,
        });

        test('going back from a route leads to the same problem', async ({
            page,
        }) => {
            await page.goto('/schedules/1');
            const link = page
                .getByRole('region', { name: 'Jalan kaki terlalu lama' })
                .getByRole('link', { name: 'Lihat rutenya' })
                .last();
            const top = () =>
                link.evaluate((it) =>
                    Math.round(it.getBoundingClientRect().top),
                );
            await link.evaluate((it) => it.scrollIntoView({ block: 'center' }));
            const before = await top();

            await link.tap();
            await expect(page).toHaveURL(/\/travel\/\d+\/\d+$/);
            await expect(page.getByRole('heading', { level: 1 })).toBeFocused();
            await page.goBack();
            await expect(page).toHaveURL('/schedules/1');
            await expect.poll(top).toBe(before);
        });

        for (const path of [
            '/schedules',
            '/schedules/1',
            '/schedules/import',
        ]) {
            test(`nothing sticks out of ${path}`, async ({ page }) => {
                await page.setViewportSize({ width: 320, height: 640 });
                await page.goto(path);
                // Also not when everything is open.
                await page.evaluate(() =>
                    document
                        .querySelectorAll('details')
                        .forEach((details) => (details.open = true)),
                );
                expect(
                    await page.evaluate(
                        () => document.documentElement.scrollWidth,
                    ),
                ).toBe(320);
            });
        }
    });
});

test.describe('in English, on a dark phone', () => {
    test.use({
        colorScheme: 'dark',
        viewport: { width: 360, height: 740 },
        hasTouch: true,
        isMobile: true,
    });

    test('a scheduler finds out why a move is impossible', async ({ page }) => {
        // Before logging in, or it would become the language of an account that
        // other tests use.
        await page.goto('/login');
        await page.getByRole('button', { name: 'English' }).tap();
        await expect(page.locator('html')).toHaveAttribute('lang', 'en');
        await page.getByLabel('Email').fill('penjadwal@example.test');
        await page.getByLabel('Password', { exact: true }).fill('password');
        await page.getByRole('button', { name: 'Log in', exact: true }).tap();
        await page.waitForURL('/dashboard');

        await page
            .getByRole('table', { name: 'Latest schedules' })
            .getByRole('link', { name: 'Jadwal contoh (data sintetis)' })
            .tap();
        await expect(page).toHaveURL('/schedules/1');
        const problem = page
            .getByRole('region', { name: 'Not enough time to travel' })
            .getByRole('listitem')
            .first();
        const [short, gap, need] = await minutes(
            problem.getByRole('paragraph').filter({ hasText: /^Impossible, / }),
        );
        expect(short).toBe(need - gap);

        await problem.getByText(`Why ${need} minutes?`).tap();
        await expect(problem.getByText(/^Ride to /)).toBeVisible();
        await expect(problem.getByText('Extra time')).toBeVisible();
    });
});
