import { Form, useFormContext } from '@inertiajs/react';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it } from 'vite-plus/test';
import messages from '@lang/id.json';
import { Field, FocusFirstError } from '@/components/field';
import { Rows } from '@/components/rows';
import { Input } from '@/components/ui/input';
import { setMessages } from '@/lib/i18n';

beforeEach(() => setMessages('id', messages));

function Lecturers({ rows }: { rows: { name: string }[] }) {
    return (
        <form aria-label="Kelas">
            <Rows
                name="lecturers"
                rows={rows}
                title={(number) => `Dosen ${number}`}
                add="Tambah dosen"
            >
                {(row, field) => (
                    <Field label="Nama" error={field('name').error}>
                        {(control) => (
                            <Input
                                {...control}
                                name={field('name').name}
                                defaultValue={row?.name}
                                autoFocus={row === undefined}
                            />
                        )}
                    </Field>
                )}
            </Rows>
        </form>
    );
}

/** What the server says after someone tried to save. */
const answer = {
    code: 'Kode ini sudah dipakai.',
    'lecturers.0.name': 'Dosen Ani belum ada.',
    'lecturers.2.name': 'Dosen Citra belum ada.',
};

function Server() {
    const form = useFormContext();

    return (
        <>
            <FocusFirstError errors={form?.errors ?? {}} />
            <button type="button" onClick={() => form?.setError(answer)}>
                Simpan
            </button>
            <Field label="Kode" error={form?.errors.code}>
                {(control) => <Input {...control} name="code" />}
            </Field>
        </>
    );
}

const values = () =>
    Object.fromEntries(
        new FormData(screen.getByRole<HTMLFormElement>('form')).entries(),
    );

describe('Rows', () => {
    it('sends every row under its own number', () => {
        render(<Lecturers rows={[{ name: 'Ani' }, { name: 'Budi' }]} />);

        const second = screen.getByRole('group', { name: 'Dosen 2' });
        expect(within(second).getByLabelText('Nama')).toHaveValue('Budi');
        expect(values()).toEqual({
            'lecturers[0][name]': 'Ani',
            'lecturers[1][name]': 'Budi',
        });
        // Nobody asked for a new row, so the focus stays where it was.
        expect(document.body).toHaveFocus();
    });

    it('starts a new row right where someone can type', async () => {
        const user = userEvent.setup();
        render(<Lecturers rows={[{ name: 'Ani' }]} />);

        await user.click(screen.getByRole('button', { name: 'Tambah dosen' }));
        expect(document.activeElement).toHaveAttribute(
            'name',
            'lecturers[1][name]',
        );
        await user.keyboard('Citra');
        expect(values()).toEqual({
            'lecturers[0][name]': 'Ani',
            'lecturers[1][name]': 'Citra',
        });
    });

    it('keeps what the other rows say when one is removed', async () => {
        const user = userEvent.setup();
        render(
            <Lecturers
                rows={[{ name: 'Ani' }, { name: 'Budi' }, { name: 'Citra' }]}
            />,
        );
        await user.type(
            screen.getAllByRole('textbox', { name: 'Nama' })[1],
            ' Contoh',
        );

        await user.click(screen.getByRole('button', { name: 'Hapus Dosen 1' }));
        expect(values()).toEqual({
            'lecturers[0][name]': 'Budi Contoh',
            'lecturers[1][name]': 'Citra',
        });
        // Its own button is gone, so the focus goes to the one that stays.
        expect(
            screen.getByRole('button', { name: 'Tambah dosen' }),
        ).toHaveFocus();
    });

    it('keeps each message with its row, and the focus where it is', async () => {
        const user = userEvent.setup();
        render(
            <Form action="/uji" method="post">
                <Server />
                <Rows
                    name="lecturers"
                    rows={['Ani', 'Budi', 'Citra']}
                    title={(number) => `Dosen ${number}`}
                    add="Tambah dosen"
                >
                    {(row, field) => (
                        <Field label="Nama" error={field('name').error}>
                            {(control) => (
                                <Input
                                    {...control}
                                    name={field('name').name}
                                    defaultValue={row}
                                />
                            )}
                        </Field>
                    )}
                </Rows>
            </Form>,
        );
        const messages = () =>
            screen
                .getAllByRole('textbox', { name: 'Nama' })
                .map((input) => [
                    (input as HTMLInputElement).value,
                    input.getAttribute('aria-invalid'),
                ]);
        await user.click(screen.getByRole('button', { name: 'Simpan' }));
        expect(screen.getByRole('textbox', { name: 'Kode' })).toHaveFocus();
        expect(messages()).toEqual([
            ['Ani', 'true'],
            ['Budi', 'false'],
            ['Citra', 'true'],
        ]);

        await user.click(screen.getByRole('button', { name: 'Hapus Dosen 1' }));
        const add = screen.getByRole('button', { name: 'Tambah dosen' });
        expect(add).toHaveFocus();
        expect(screen.queryByText('Dosen Ani belum ada.')).toBeNull();
        expect(messages()).toEqual([
            ['Budi', 'false'],
            ['Citra', 'true'],
        ]);

        // Nobody has checked a new row yet, not even in the place of Citra.
        await user.click(screen.getByRole('button', { name: 'Hapus Dosen 2' }));
        await user.click(add);
        expect(messages()).toEqual([
            ['Budi', 'false'],
            ['', 'false'],
        ]);
        await user.click(screen.getByRole('button', { name: 'Simpan' }));
        expect(messages()).toEqual([
            ['Budi', 'true'],
            ['', 'false'],
        ]);
    });

    it('counts a row that was added or removed as unsaved work', async () => {
        const user = userEvent.setup();
        render(
            <Form action="/uji" method="post">
                {({ isDirty }) => (
                    <>
                        <Rows
                            name="lecturers"
                            rows={['Ani']}
                            title={(number) => `Dosen ${number}`}
                            add="Tambah dosen"
                        >
                            {(row, field) => (
                                <input name={field().name} defaultValue={row} />
                            )}
                        </Rows>
                        <output>{isDirty ? 'belum tersimpan' : 'sama'}</output>
                    </>
                )}
            </Form>,
        );
        const state = screen.getByRole('status');
        expect(state).toHaveTextContent('sama');

        await user.click(screen.getByRole('button', { name: 'Tambah dosen' }));
        await waitFor(() => expect(state).toHaveTextContent('belum tersimpan'));
        await user.click(screen.getByRole('button', { name: 'Hapus Dosen 2' }));
        await waitFor(() => expect(state).toHaveTextContent('sama'));
        await user.click(screen.getByRole('button', { name: 'Hapus Dosen 1' }));
        await waitFor(() => expect(state).toHaveTextContent('belum tersimpan'));
    });

    it('also works for a list of plain texts', () => {
        render(
            <form aria-label="Kelas">
                <Rows
                    name="groups"
                    rows={['TPL A']}
                    title={(number) => `Kelompok ${number}`}
                    add="Tambah kelompok"
                >
                    {(row, field) => (
                        <input
                            aria-label="Nama"
                            name={field().name}
                            defaultValue={row}
                        />
                    )}
                </Rows>
            </form>,
        );

        expect(values()).toEqual({ 'groups[0]': 'TPL A' });
    });
});
