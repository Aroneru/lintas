import type { Page } from '@playwright/test';
import { expect, tabTo, test } from './app';
import { importSchedule } from './schedule-file';

test.use({ person: 'penjadwal' });

/**
 * Types a time in the morning. Some computers count to 12 and also want an "a"
 * for "AM". The others ignore it.
 */
const typeMorning = (page: Page, time: string) =>
    page.keyboard.type(`${time}a`);

test('the keyboard alone adds a class, corrects it and deletes it', async ({
    page,
}) => {
    const { keyboard } = page;
    const path = await importSchedule(page, 'Uji kelas', [
        'UJI301,Uji Kelas,kuliah,2,3,UJI C,30,Eka Contoh,Senin,08:00,,SIN-CLB-C2.02,,,',
    ]);
    await tabTo(page, page.getByRole('link', { name: 'Kelas', exact: true }));
    await keyboard.press('Enter');
    await tabTo(page, page.getByRole('link', { name: 'Tambah kelas' }));
    await keyboard.press('Enter');
    await expect(
        page.getByRole('heading', { level: 1, name: 'Kelas baru' }),
    ).toBeFocused();

    // A course has one name, so people only need its code.
    const course = page.getByLabel('Nama mata kuliah');
    await tabTo(page, page.getByLabel('Kode mata kuliah'));
    await keyboard.type('uji301');
    await expect(course).toHaveValue('Uji Kelas');
    await expect(course).not.toBeEditable();
    await tabTo(page, page.getByRole('radio', { name: 'Kuliah' }));
    await keyboard.press('ArrowRight');
    await expect(page.getByRole('radio', { name: 'Praktikum' })).toBeChecked();
    await tabTo(page, page.getByLabel('SKS'));
    await keyboard.type('1');
    await tabTo(page, page.getByRole('combobox', { name: 'Kelompok 1' }));
    await keyboard.type('UJI C');
    await tabTo(page, page.getByLabel('Nama atau kode'));
    await keyboard.type('Eka Contoh');
    await tabTo(page, page.getByLabel('Hari'));
    await keyboard.type('Senin');
    await tabTo(page, page.getByLabel('Jam mulai'));
    await typeMorning(page, '0900');
    await expect(
        page.getByText('Selesai 10.40, setelah 100 menit'),
    ).toBeVisible();
    await tabTo(page, page.getByLabel('Ruang (opsional)'));
    await keyboard.type('SIN-CLB-C2.02');
    const save = page.getByRole('button', { name: 'Simpan' });
    await tabTo(page, save);
    await keyboard.press('Enter');

    // What it runs into shows right after saving.
    await expect(page).toHaveURL(/\/schedules\/\d+\?class=\d+$/);
    const problems = page.getByRole('status').filter({ hasText: /masalah$/ });
    const change = page.getByRole('link', { name: 'Ubah kelas', exact: true });
    await expect(problems).toHaveText('3 masalah');
    await expect(page.getByRole('main').locator('h3')).toHaveText([
        'Dosen bentrok',
        'Kelompok bentrok',
        'Ruang bentrok',
    ]);

    await tabTo(page, change);
    await keyboard.press('Enter');
    await tabTo(page, page.getByLabel('Jam mulai'));
    await typeMorning(page, '1000');
    await tabTo(page, save);
    await keyboard.press('Enter');
    await expect(problems).toHaveText('Tidak ada masalah');

    await tabTo(page, change);
    await keyboard.press('Enter');
    await tabTo(page, page.getByRole('button', { name: 'Hapus', exact: true }));
    await keyboard.press('Enter');
    await tabTo(page, page.getByRole('button', { name: 'Hapus kelas' }));
    await keyboard.press('Enter');
    await expect(page).toHaveURL(`${path}/classes`);
    await expect(page.getByRole('rowheader')).toHaveText([
        'UJI301 Uji KelasKuliah',
    ]);
});

test('removing a row leaves everything else as it was', async ({ page }) => {
    await page.goto('/schedules/1/classes/create');
    await page.getByLabel('Kode mata kuliah').fill('UJI302');
    await page.getByLabel('Nama mata kuliah').fill('Uji Baris');
    await page.getByLabel('SKS').fill('2');
    const group = page.getByRole('combobox', { name: 'Kelompok 1' });
    await group.fill('Tidak Ada A');
    const lecturers = page.getByRole('group', { name: /^Dosen \d$/ });
    const weeks = lecturers.last().getByLabel('Minggu');
    await lecturers.getByLabel('Nama atau kode').fill('Siapa Ini');
    await page.getByRole('button', { name: 'Tambah dosen' }).click();
    const second = lecturers.nth(1);
    await expect(second.getByLabel('Nama atau kode')).toBeFocused();
    await second.getByLabel('Nama atau kode').fill('Dosen Fiktif 01');
    await weeks.fill('kapan saja');
    await page.getByRole('button', { name: 'Simpan' }).click();

    const unknown = page.getByText('Kelompok Tidak Ada A belum ada');
    await expect(unknown).toBeVisible();
    await expect(group).toBeFocused();
    await expect(page.getByText('Dosen Siapa Ini belum ada')).toBeVisible();
    await expect(weeks).toHaveAttribute('aria-invalid', 'true');

    await page.getByRole('button', { name: 'Hapus Dosen 1' }).click();
    await expect(
        page.getByRole('button', { name: 'Tambah dosen' }),
    ).toBeFocused();
    await expect(page.getByText('Dosen Siapa Ini belum ada')).toHaveCount(0);
    await expect(unknown).toBeVisible();
    await expect(lecturers).toHaveCount(1);
    await expect(lecturers.getByLabel('Nama atau kode')).toHaveValue(
        'Dosen Fiktif 01',
    );
    await expect(weeks).toHaveValue('kapan saja');
    await expect(weeks).toHaveAttribute('aria-invalid', 'true');
});

test('a class can be in a room from the list, online or in the field', async ({
    page,
}) => {
    await importSchedule(page, 'Uji tempat', [
        'UJI303,Uji Tempat,kuliah,2,3,UJI D,30,,Selasa,08:00,,,,,',
    ]);
    await page.getByRole('link', { name: 'Kelas', exact: true }).click();
    await page.getByRole('link', { name: /^UJI303/ }).click();
    const room = page.getByLabel('Ruang (opsional)');
    const zone = page.getByLabel('Zona');
    const save = page.getByRole('button', { name: 'Simpan' });
    const change = page.getByRole('link', { name: 'Ubah kelas', exact: true });
    const main = page.getByRole('main');
    await expect(zone).toBeHidden();

    // The browser fills in the whole suggestion, not only the code.
    const suggestion = await page
        .locator('#rooms option')
        .first()
        .getAttribute('value');
    const [code] = suggestion!.split(' (');
    expect(suggestion).toMatch(/^SIN-\S+ \(.+, \d+ orang\)$/);
    await room.fill(suggestion!);
    await save.click();
    await expect(main.locator('.plate').first()).toHaveText(code);

    await change.click();
    await expect(room).toHaveValue(suggestion!);
    await page.getByRole('radio', { name: 'Daring' }).check();
    await expect(room).toBeHidden();
    await save.click();
    await expect(main.getByText('Daring', { exact: true })).toBeVisible();

    await change.click();
    await page.getByRole('radio', { name: 'Lapangan' }).check();
    await zone.selectOption('Dramaga FAPERTA');
    await save.click();
    await expect(main.getByText('Dramaga FAPERTA')).toBeVisible();
});

test('the list leads to what is missing and to the problems of a class', async ({
    page,
}) => {
    await page.goto('/schedules/1');
    await page.getByText(/^Sebagian belum bisa diperiksa/).click();
    const missing = page.getByRole('link', { name: /^\d+ kelas tanpa/ });
    const [count] = (await missing.first().textContent())!.match(/\d+/)!;
    await missing.first().click();
    const show = page.getByLabel('Tampilkan', { exact: true });
    const found = page.getByRole('status').filter({ hasText: /^\d+ kelas$/ });
    await expect(found).toHaveText(`${count} kelas`);
    await expect(show).not.toHaveValue('');

    await page.getByRole('link', { name: 'Tampilkan semua kelas' }).click();
    await expect(found).toHaveText('306 kelas');
    await expect(show).toHaveValue('');
    const search = page.getByLabel('Cari mata kuliah');
    await search.fill('sin-aku101');
    await search.press('Enter');
    await expect(found).toHaveText('6 kelas');
    await expect(search).toBeFocused();

    await page
        .getByRole('row')
        .filter({ hasText: 'AKU A, semester 1' })
        .getByRole('link', { name: '1 masalah' })
        .click();
    await expect(
        page.getByRole('heading', { name: /^SIN-AKU101 Pengantar Akuntansi/ }),
    ).toBeVisible();
    await expect(page.getByRole('main').locator('h4')).toHaveCount(1);
    await page.getByRole('link', { name: /^Lihat semua masalah/ }).click();
    await expect(page).toHaveURL('/schedules/1');
});
