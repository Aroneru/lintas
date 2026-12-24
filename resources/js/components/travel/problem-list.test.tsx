import { render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vite-plus/test';
import id from '@lang/id.json';
import { ProblemList } from '@/components/travel/problem-list';
import { setMessages } from '@/lib/i18n';

beforeEach(() => setMessages('id', id));

const places = [
    { id: 1, code: 'FEM', name: 'Fakultas Ekonomi', campus: 'Dramaga' },
    { id: 2, code: null, name: 'Kampus IPB Cilibende', campus: 'Cilibende' },
];

describe('ProblemList', () => {
    it('leads to every pair without a time', () => {
        render(
            <ProblemList
                places={places}
                problems={{
                    missing: [
                        [1, 2],
                        [2, 1],
                    ],
                    outdated: [],
                }}
            />,
        );

        const notice = screen.getByText(
            '2 pasang tempat belum punya waktu tempuh',
        ).parentElement!;
        expect(
            within(notice)
                .getAllByRole('link', { hidden: true })
                .map((link) => [link.textContent, link.getAttribute('href')]),
        ).toEqual([
            ['FEM ke Cilibende', '/travel/1/2'],
            ['Cilibende ke FEM', '/travel/2/1'],
        ]);
    });

    it('names the zones that changed on the map', () => {
        render(
            <ProblemList
                places={places}
                problems={{ missing: [], outdated: [2] }}
            />,
        );

        expect(
            screen.getByText('1 zona berubah setelah rutenya dihitung'),
        ).toBeInTheDocument();
        expect(screen.getByText(/Cilibende/)).toBeInTheDocument();
        expect(
            screen.getByText('php artisan lintas:travel-times'),
        ).toBeVisible();
    });

    it('shows nothing when there is nothing to do', () => {
        const { container } = render(
            <ProblemList
                places={places}
                problems={{ missing: [], outdated: [] }}
            />,
        );

        expect(container).toBeEmptyDOMElement();
    });
});
