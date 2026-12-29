import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it } from 'vite-plus/test';
import messages from '@lang/id.json';
import {
    CheckboxGroup,
    Field,
    FocusFirstError,
    RadioGroup,
} from '@/components/field';
import { Input } from '@/components/ui/input';
import { setMessages } from '@/lib/i18n';

beforeEach(() => setMessages('id', messages));

function NameAndEmail({ errors }: { errors: Record<string, string> }) {
    return (
        <form>
            <FocusFirstError errors={errors} />
            <Field label="Nama" hint="Sesuai KTP" error={errors.name}>
                {(control) => <Input {...control} name="name" />}
            </Field>
            <Field label="Email" error={errors.email} optional>
                {(control) => <Input {...control} name="email" />}
            </Field>
        </form>
    );
}

describe('Field', () => {
    it('connects the label, hint and error with the control', () => {
        const { rerender } = render(<NameAndEmail errors={{}} />);

        const name = screen.getByRole('textbox', { name: 'Nama' });
        expect(name).toHaveAccessibleDescription('Sesuai KTP');
        expect(name).not.toBeInvalid();
        expect(
            screen.getByRole('textbox', { name: 'Email (opsional)' }),
        ).not.toHaveAccessibleDescription();

        rerender(<NameAndEmail errors={{ name: 'Nama wajib diisi.' }} />);
        expect(name).toBeInvalid();
        expect(name).toHaveAccessibleDescription(
            'Sesuai KTP Nama wajib diisi.',
        );
    });

    it('moves focus to the first field with an error', () => {
        const { rerender } = render(<NameAndEmail errors={{}} />);
        expect(document.body).toHaveFocus();

        rerender(<NameAndEmail errors={{ email: 'Email salah.' }} />);
        expect(
            screen.getByRole('textbox', { name: 'Email (opsional)' }),
        ).toHaveFocus();

        rerender(
            <NameAndEmail
                errors={{ email: 'Email salah.', name: 'Nama salah.' }}
            />,
        );
        expect(screen.getByRole('textbox', { name: 'Nama' })).toHaveFocus();
    });
});

describe('CheckboxGroup', () => {
    it('is one question with several answers', () => {
        render(
            <CheckboxGroup
                label="Peran"
                name="roles"
                options={[
                    { value: 'student', label: 'Mahasiswa' },
                    { value: 'lecturer', label: 'Dosen', hint: 'Mengajar' },
                ]}
                selected={['lecturer']}
                error="Pilih paling sedikit satu."
            />,
        );

        expect(screen.getByRole('group', { name: 'Peran' })).toBeVisible();
        const lecturer = screen.getByRole('checkbox', { name: /Dosen/ });
        expect(lecturer).toBeChecked();
        expect(lecturer).toHaveAttribute('name', 'roles[]');
        expect(lecturer).toHaveAccessibleDescription(
            'Pilih paling sedikit satu.',
        );
    });
});

describe('RadioGroup', () => {
    it('is one question with one answer', async () => {
        const answers: string[] = [];
        const user = userEvent.setup();
        render(
            <RadioGroup
                label="Tempat"
                name="delivery"
                options={[
                    { value: 'on_site', label: 'Di ruang' },
                    { value: 'online', label: 'Daring' },
                ]}
                selected="on_site"
                onChoose={(answer) => answers.push(answer)}
            />,
        );

        const group = screen.getByRole('radiogroup', { name: 'Tempat' });
        const online = within(group).getByRole('radio', { name: 'Daring' });
        expect(within(group).getByLabelText('Di ruang')).toBeChecked();

        // From one answer to the next with the arrow keys.
        await user.tab();
        await user.keyboard('{ArrowDown}');
        expect(online).toBeChecked();
        expect(online).toHaveAttribute('name', 'delivery');
        expect(answers).toEqual(['online']);
    });
});
