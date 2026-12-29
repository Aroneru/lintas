import { expect } from '@playwright/test';
import type { Page } from '@playwright/test';

const COLUMNS =
    'kode_mk,nama_mk,jenis,sks,semester,kelompok,peserta,dosen,hari,jam_mulai,jam_selesai,ruang,jenis_ruang,fasilitas,minggu';

/** A file with these classes, as if someone had saved it in Excel. */
export const scheduleFile = (name: string, classes: string[]) => ({
    name: `${name}.csv`,
    mimeType: 'text/csv',
    buffer: Buffer.from([COLUMNS, ...classes].join('\n')),
});

/** For tests that change classes: a schedule of their own. Opens its page. */
export async function importSchedule(
    page: Page,
    name: string,
    classes: string[],
): Promise<string> {
    await page.goto('/schedules/import');
    await page
        .getByLabel('File jadwal')
        .setInputFiles(scheduleFile(name, classes));
    await page.getByRole('button', { name: 'Periksa file' }).click();
    await page.getByRole('button', { name: /^Simpan \d+ kelas$/ }).click();
    await expect(page).toHaveURL(/\/schedules\/\d+$/);

    return new URL(page.url()).pathname;
}
