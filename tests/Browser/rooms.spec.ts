import { expect, focusRing, test } from './app';

test.describe('as a student', () => {
    test.use({ person: 'mahasiswa' });

    test('searching keeps the filters and the place on the page', async ({
        page,
    }) => {
        await page.goto('/rooms');
        const search = page.getByLabel('Cari kode ruang atau gedung');
        await page.getByText('Saringan lain').click();
        await page.getByLabel('Jenis ruang').selectOption('Auditorium');
        await search.fill('sin-');
        await search.press('Enter');

        await expect(page).toHaveURL(/\?search=sin-&type=auditorium$/);
        await expect(page.getByRole('status')).toHaveText(/^\d+ ruang$/);
        await expect(search).toBeFocused();
        await expect(page.getByLabel('Jenis ruang')).toHaveValue('auditorium');

        await page.getByRole('link', { name: 'Tampilkan semua ruang' }).click();
        await expect(page).toHaveURL('/rooms');
        await expect(search).toHaveValue('');
    });

    test('the map leads to the rooms of a building and back', async ({
        page,
    }) => {
        await page.goto('/map/dramaga');
        await page.getByRole('link', { name: /^Gedung CCR .*ruang$/ }).click();
        await page.getByRole('link', { name: /^\d+ ruang$/ }).click();
        await expect(
            page.getByText(/^Hanya ruang di Gedung CCR/),
        ).toBeVisible();

        await page
            .getByRole('rowheader')
            .first()
            .getByRole('link', { name: /Ruang contoh$/ })
            .click();
        const onMap = page.getByRole('link', { name: 'Lihat di peta' });
        await expect(onMap).toBeVisible();
        await expect(page.getByRole('link', { name: 'Ubah' })).toBeHidden();
        await onMap.click();
        await expect(
            page.getByRole('heading', { name: /^Gedung CCR/ }),
        ).toBeVisible();
    });
});

test.describe('as a room manager', () => {
    test.use({ person: 'ruang' });

    test('a room can be added, closed, changed and deleted', async ({
        page,
    }) => {
        await page.goto('/rooms');
        await page.getByRole('link', { name: 'Tambah ruang' }).click();
        await expect(
            page.getByRole('heading', { name: 'Ruang baru' }),
        ).toBeVisible();
        await page.getByLabel('Kode ruang').fill('SIN-COBA');
        await page
            .getByRole('combobox', { name: 'Gedung' })
            .selectOption('Graha Widya Wisuda, zona GWW');
        await page.getByLabel('Lantai').fill('1');
        await page.getByLabel('Kapasitas').fill('80');
        await page.getByLabel('proyektor').check();
        await page.getByLabel('Fasilitas lain').fill('Papan tulis');
        await page.getByRole('button', { name: 'Simpan' }).click();

        // This start of a code is only for the invented rooms.
        await expect(
            page.getByText('Kode yang diawali SIN- hanya untuk ruang contoh.'),
        ).toBeVisible();
        await expect(page.getByLabel('Kode ruang')).toBeFocused();
        await page.getByLabel('Kode ruang').fill('GWW COBA');
        await page.getByRole('button', { name: 'Simpan' }).click();

        await expect(
            page.getByRole('heading', { name: 'GWW COBA' }),
        ).toBeVisible();
        await expect(page.getByText('Papan tulis, proyektor')).toBeVisible();

        await page
            .getByRole('button', { name: 'Tutup untuk sementara' })
            .click();
        const dialog = page.getByRole('dialog');
        await dialog.getByLabel('Mulai').fill('2031-01-06T07:00');
        await dialog.getByLabel('Sampai').fill('2031-01-05T17:00');
        await dialog.getByLabel('Alasan').fill('Pengecatan');
        await dialog.getByRole('button', { name: 'Tutup ruang' }).click();
        await expect(
            dialog.getByText('Waktu selesai harus setelah waktu mulai.'),
        ).toBeVisible();
        await dialog.getByLabel('Sampai').fill('2031-01-07T17:00');
        await dialog.getByRole('button', { name: 'Tutup ruang' }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText('Pengecatan')).toBeVisible();
        // Whoever opens this page later gets it from the server first. If the
        // browser wrote the time differently, React would report an error.
        await page.reload();
        await page
            .getByRole('button', {
                name: 'Buka lagi 6 Jan 2031, 07.00 – 7 Jan 2031, 17.00',
            })
            .click();
        await expect(page.getByText('Pengecatan')).toBeHidden();

        await page.getByRole('link', { name: 'Ubah' }).click();
        await page.getByLabel('Kapasitas').fill('90');
        const questions: string[] = [];
        page.once('dialog', (dialog) => {
            questions.push(dialog.message());
            void dialog.dismiss();
        });
        await page.getByRole('link', { name: 'Batal' }).click();
        await expect(page.getByLabel('Kapasitas')).toHaveValue('90');
        expect(questions).toHaveLength(1);
        await page.getByRole('button', { name: 'Simpan' }).click();
        await expect(page.getByText('90 orang')).toBeVisible();

        await page.getByRole('button', { name: 'Hapus' }).click();
        await dialog.getByRole('button', { name: 'Hapus ruang' }).click();
        await expect(page).toHaveURL('/rooms');
        await expect(page.getByText('Ruang GWW COBA dihapus')).toBeVisible();
    });

    test('rooms from a file are checked first and saved after that', async ({
        page,
    }) => {
        const csv = (name: string, room: string) => ({
            name,
            mimeType: 'text/csv',
            buffer: Buffer.from(
                `kode_ruang,kampus,gedung,lantai,kapasitas,jenis_ruang,fasilitas,akses_kursi_roda,kode_lain,pengelola,status,catatan\n${room}`,
            ),
        });

        await page.goto('/rooms');
        await page.getByRole('link', { name: 'Impor dari Excel' }).click();
        const file = page.getByLabel('File ruang');
        const check = page.getByRole('button', { name: 'Periksa file' });

        await file.setInputFiles({
            ...csv('lain.csv', ''),
            buffer: Buffer.from('a,b'),
        });
        await check.click();
        await expect(
            page.getByText(/^lain.csv: Baris pertama harus berisi judul kolom/),
        ).toBeVisible();
        await expect(file).toBeFocused();

        await file.setInputFiles(
            csv('salah.csv', 'GWW IMPOR,Dramaga,GWW,1,banyak,kelas,,,,,,'),
        );
        await check.click();
        const result = page.getByRole('heading', { name: /^Hasil periksa/ });
        await expect(result).toHaveText('Hasil periksa salah.csv');
        await expect(result).toBeFocused();
        await expect(result).toHaveAccessibleDescription(
            /^1 baris perlu diperbaiki/,
        );
        await expect(page.getByRole('row').nth(1)).toHaveText(
            /2GWW IMPOR\s*kapasitas\s*Isi dengan angka bulat\.$/,
        );
        // Browsers can't send a file again once it was changed on the disk.
        await expect(file).toHaveValue('');

        await file.setInputFiles(
            csv('benar.csv', 'GWW IMPOR,Dramaga,GWW,1,45,kelas,,,,,,'),
        );
        await check.click();
        await expect(result).toHaveText('Hasil periksa benar.csv');
        await expect(result).toBeFocused();
        await page.getByRole('button', { name: 'Simpan 1 ruang' }).click();

        await expect(page).toHaveURL('/rooms');
        await expect(
            page.getByText('Impor selesai: 1 ruang baru, 0 ruang diubah'),
        ).toBeVisible();
        await page.getByLabel('Cari kode ruang atau gedung').fill('gww impor');
        await page.keyboard.press('Enter');
        await expect(
            page.getByRole('rowheader', { name: 'GWW IMPOR' }),
        ).toBeVisible();
    });

    test.describe('on a phone', () => {
        test.use({
            viewport: { width: 360, height: 740 },
            hasTouch: true,
            isMobile: true,
        });

        test('rooms further down are only drawn when they come into sight', async ({
            page,
        }) => {
            await page.goto('/rooms');
            const last = page.getByRole('rowheader').last();
            // Otherwise each key typed in the search would draw all of them.
            const skipped = () =>
                last.evaluate(
                    (cell) =>
                        !cell.checkVisibility({ contentVisibilityAuto: true }),
                );

            expect(await skipped()).toBe(true);
            await last.scrollIntoViewIfNeeded();
            await expect.poll(skipped).toBe(false);
        });

        test('every room can be reached with the keyboard, its focus ring whole', async ({
            page,
        }) => {
            await page.goto('/rooms');
            const rooms = page.getByRole('table').getByRole('link');
            const count = await rooms.count();
            expect(count).toBeGreaterThan(10);

            await rooms.first().focus();
            for (let index = 1; index < count; index++) {
                await page.keyboard.press('Tab');
                await expect(rooms.nth(index)).toBeFocused();
                expect(await focusRing(page)).toEqual({
                    shown: true,
                    cutOff: 0,
                });
            }
            await expect(rooms.last()).toBeInViewport();
        });

        for (const path of [
            '/rooms',
            '/rooms/1',
            '/rooms/1/edit',
            '/rooms/import',
        ]) {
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
    });
});
