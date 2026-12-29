import { render, screen } from '@testing-library/react';
import { beforeEach, expect, it, vi } from 'vite-plus/test';
import messages from '@lang/id.json';
import { ClassLecturers } from '@/components/schedules/class-parts';
import { setMessages } from '@/lib/i18n';

beforeEach(() => setMessages('id', messages));

it('shows two lecturers with the same name', () => {
    const complaints = vi.spyOn(console, 'error');

    render(
        <ClassLecturers
            lecturers={[
                { name: 'Ani Contoh', weeks: null },
                { name: 'Ani Contoh', weeks: null },
            ]}
        />,
    );

    expect(screen.getAllByText('Ani Contoh')).toHaveLength(2);
    expect(complaints).not.toHaveBeenCalled();
});
