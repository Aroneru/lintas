import { expect, test } from './app';

test.use({ person: 'penjadwal' });

test('a practical group finds its class, and keeps standing without it', async ({
    page,
}) => {
    const add = async (name: string) => {
        await page.goto('/groups');
        await page.getByRole('link', { name: 'Tambah kelompok' }).click();
        await page.getByLabel('Nama kelompok', { exact: true }).fill(name);
        await page.getByLabel('Semester mahasiswa').fill('3');
        await page.getByRole('button', { name: 'Simpan' }).click();
        await expect(
            page.getByText(`Kelompok ${name}, semester 3 ditambahkan`),
        ).toBeVisible();
    };
    const part = page.getByRole('row').filter({ hasText: 'UJI Z P1' });
    await add('UJI Z');
    await add('UJI Z P1');
    await page.goto('/groups?search=uji+z');
    await expect(part.getByRole('cell')).toHaveText(['3', 'UJI Z']);

    await page.getByRole('link', { name: 'UJI Z', exact: true }).click();
    await page.getByRole('button', { name: 'Hapus', exact: true }).click();
    await page.getByRole('button', { name: 'Hapus kelompok' }).click();
    await expect(
        page.getByText('Kelompok UJI Z, semester 3 dihapus'),
    ).toBeVisible();
    await page.goto('/groups?search=uji+z');
    await expect(part.getByRole('cell')).toHaveText(['3', '']);
});

test('a lecturer can have times without classes', async ({ page }) => {
    await page.goto('/lecturers/create');
    const time = page.getByRole('group', { name: 'Waktu 1' });
    await page.getByRole('button', { name: 'Tambah waktu' }).click();
    await expect(time.getByLabel('Hari')).toBeFocused();

    // Nobody loses a row by accident, even an empty one.
    const questions: string[] = [];
    page.once('dialog', (dialog) => {
        questions.push(dialog.message());
        void dialog.dismiss();
    });
    await page.getByRole('link', { name: 'Batal' }).click();
    expect(questions).toHaveLength(1);

    await page.getByLabel('Nama', { exact: true }).fill('Uji Dosen');
    await time.getByLabel('Hari').selectOption('Rabu');
    await time.getByLabel('Mulai').fill('10:00');
    await time.getByLabel('Selesai').fill('08:00');
    await page.getByRole('button', { name: 'Simpan' }).click();
    await expect(time.getByLabel('Selesai')).toBeFocused();
    await time.getByLabel('Selesai').fill('12:00');
    await page.getByRole('button', { name: 'Simpan' }).click();

    await expect(page.getByText('Dosen Uji Dosen ditambahkan')).toBeVisible();
    await page.goto('/lecturers?search=uji+dosen');
    await expect(
        page.getByRole('row').filter({ hasText: 'Uji Dosen' }),
    ).toContainText('Rabu, 10.00–12.00');
});

test('a break that nobody uses stops being a problem', async ({ page }) => {
    const use = async (used: boolean) => {
        await page.goto('/rules');
        await page
            .getByRole('group', { name: 'Istirahat 1' })
            .getByLabel('Dipakai')
            .setChecked(used);
        await page.getByRole('button', { name: 'Simpan' }).click();
        await expect(page.getByText('Aturan tersimpan')).toBeVisible();
    };
    const check = async () => {
        await page.goto('/schedules/1');
        await page.getByRole('button', { name: 'Periksa lagi' }).click();
        await expect(outdated).toHaveCount(0);
    };
    const outdated = page.getByText(/^Ada yang berubah/);
    const hits = page
        .getByRole('navigation', { name: 'Jenis masalah' })
        .getByRole('link', { name: /^Kena istirahat/ });
    await page.goto('/schedules/1');
    const before = await hits.textContent();

    await use(false);
    await page.goto('/schedules/1');
    await expect(outdated).toBeVisible();
    await check();
    await expect(hits).not.toHaveText(before!);

    // Other tests count on it.
    await use(true);
    await check();
    await expect(hits).toHaveText(before!);
});

test('a semester says which of its dates is wrong', async ({ page }) => {
    await page.goto('/rules');
    await page.getByRole('link', { name: 'Semester', exact: true }).click();
    await page.getByRole('link', { name: 'Tambah semester' }).click();
    for (const [label, value] of [
        ['Nama', 'Uji 2030/2031'],
        ['Hari pertama kuliah', '2031-01-27'],
        ['UTS mulai', '2031-03-17'],
        ['UTS selesai', '2031-03-10'],
        ['UAS mulai', '2031-05-26'],
        ['UAS selesai', '2031-06-07'],
    ]) {
        await page.getByLabel(label, { exact: true }).fill(value);
    }
    await page.getByRole('button', { name: 'Simpan' }).click();
    await expect(page.getByLabel('UTS selesai')).toBeFocused();
    await page.getByLabel('UTS selesai').fill('2031-03-29');
    await page.getByRole('button', { name: 'Simpan' }).click();

    await expect(
        page.getByRole('row').filter({ hasText: 'Uji 2030/2031' }),
    ).toContainText('17 Mar 2031 – 29 Mar 2031');
    await page.getByRole('link', { name: 'Uji 2030/2031' }).click();
    await page.getByRole('button', { name: 'Hapus', exact: true }).click();
    await page.getByRole('button', { name: 'Hapus semester' }).click();
    await expect(
        page.getByText('Semester Uji 2030/2031 dihapus'),
    ).toBeVisible();
});

test.describe('on a narrow phone', () => {
    test.use({
        viewport: { width: 320, height: 640 },
        hasTouch: true,
        isMobile: true,
    });

    test('nothing sticks out', async ({ page }) => {
        for (const path of [
            '/schedules/1?class=8',
            '/schedules/1/classes',
            '/schedules/1/classes/8/edit',
            '/groups',
            '/groups/1/edit',
            '/lecturers',
            '/lecturers/5/edit',
            '/rules',
            '/terms',
            '/terms/1/edit',
        ]) {
            await page.goto(path);
            expect(
                await page.evaluate(() => document.documentElement.scrollWidth),
                path,
            ).toBe(320);
        }
    });
});
