import { act, render } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { LoadingBar } from '@/components/loading-bar';

type Visit = { showProgress: boolean };

const fire = (name: string, detail: object) =>
    act(() => {
        document.dispatchEvent(new CustomEvent(`inertia:${name}`, { detail }));
    });

const wait = (ms: number) =>
    act(() => {
        vi.advanceTimersByTime(ms);
    });

const page = (): Visit => ({ showProgress: true });
const background = (): Visit => ({ showProgress: false });

function bar() {
    const { container } = render(<LoadingBar />);

    return container.firstElementChild as HTMLElement;
}

beforeEach(() => {
    vi.useFakeTimers();
});

afterEach(() => {
    vi.useRealTimers();
});

describe('LoadingBar', () => {
    it('appears when a page takes longer than a moment, and goes when it is there', () => {
        const element = bar();
        const visit = page();

        fire('start', { visit });
        wait(249);
        expect(element).toHaveAttribute('data-state', 'idle');

        wait(1);
        expect(element).toHaveAttribute('data-state', 'loading');

        fire('finish', { visit });
        expect(element).toHaveAttribute('data-state', 'done');
    });

    it('stays away when a page comes quickly', () => {
        const element = bar();
        const visit = page();

        fire('start', { visit });
        wait(100);
        fire('finish', { visit });
        wait(1000);

        expect(element).toHaveAttribute('data-state', 'idle');
    });

    it('stays away while data loads in the background', () => {
        const element = bar();
        const visit = background();

        fire('start', { visit });
        wait(1000);
        expect(element).toHaveAttribute('data-state', 'idle');

        fire('finish', { visit });
        expect(element).toHaveAttribute('data-state', 'idle');
    });

    it('ends with its own page, not with data that loaded meanwhile', () => {
        const element = bar();
        const visit = page();
        const data = background();

        fire('start', { visit });
        wait(300);
        fire('start', { visit: data });
        fire('finish', { visit: data });
        expect(element).toHaveAttribute('data-state', 'loading');

        fire('finish', { visit });
        expect(element).toHaveAttribute('data-state', 'done');
    });

    it('shows how much of an upload is sent', () => {
        const element = bar();
        const visit = page();

        fire('start', { visit });
        wait(250);
        fire('progress', { progress: { percentage: 40 } });

        expect(element).toHaveAttribute('data-state', 'sending');
        expect(element.style.transform).toBe('scaleX(0.4)');
    });
});
