import type { Page } from '@playwright/test';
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
    });
});
