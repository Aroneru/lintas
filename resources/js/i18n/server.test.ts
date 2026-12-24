import { expect, it, vi } from 'vite-plus/test';
import * as i18n from '@/lib/i18n';

vi.mock('@/lib/i18n', { spy: true });

/** Loading all files takes a few seconds, on a busy computer many more. */
const TIMEOUT_MS = 120_000;

/**
 * The server loads every file once, before it knows anyone's language. A text
 * looked up at that moment stays its internal name, for everyone.
 */
it(
    'looks up no texts while files load',
    async () => {
        const files = import.meta.glob([
            '../{components,hooks,layouts,lib,map,pages}/**/*.{ts,tsx}',
            '!../**/*.test.{ts,tsx}',
        ]);
        await Promise.all(Object.values(files).map((load) => load()));

        expect(Object.keys(files).length).toBeGreaterThan(80);
        expect(vi.mocked(i18n.t).mock.calls).toEqual([]);
        expect(vi.mocked(i18n.tn).mock.calls).toEqual([]);
        expect(vi.mocked(i18n.number).mock.calls).toEqual([]);
        expect(vi.mocked(i18n.locale).mock.calls).toEqual([]);
    },
    TIMEOUT_MS,
);
