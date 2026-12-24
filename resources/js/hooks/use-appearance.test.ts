import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { initializeTheme, toggleAppearance } from '@/hooks/use-appearance';

let deviceIsDark: boolean;
let deviceChanged: (() => void)[];

function setDevice(mode: 'light' | 'dark') {
    deviceIsDark = mode === 'dark';
    deviceChanged.forEach((tell) => tell());
}

/** Someone opens the app on a device that uses this mode. */
function open(device: 'light' | 'dark', saved?: string) {
    deviceIsDark = device === 'dark';

    if (saved) {
        localStorage.setItem('appearance', saved);
    }

    initializeTheme();
}

const mode = () =>
    document.documentElement.classList.contains('dark') ? 'dark' : 'light';

const savedInCookie = () => /appearance=(\w+)/.exec(document.cookie)?.[1];

beforeEach(() => {
    deviceChanged = [];
    localStorage.clear();
    vi.stubGlobal('matchMedia', () => ({
        matches: deviceIsDark,
        addEventListener: (_: string, tell: () => void) =>
            deviceChanged.push(tell),
    }));
});

describe('switching between light and dark', () => {
    it('is remembered, also for the server', () => {
        open('light');
        toggleAppearance();

        expect(mode()).toBe('dark');
        expect(localStorage.getItem('appearance')).toBe('dark');
        expect(savedInCookie()).toBe('dark');
    });

    it('starts from what is on the screen', () => {
        open('dark');
        toggleAppearance();
        expect(mode()).toBe('light');
        expect(savedInCookie()).toBe('light');
    });

    it('follows the device again after switching back', () => {
        open('light');
        toggleAppearance();
        toggleAppearance();
        expect(mode()).toBe('light');
        expect(savedInCookie()).toBe('system');

        setDevice('dark');
        expect(mode()).toBe('dark');
    });

    it('stays when the device happens to change to the same mode', () => {
        open('light');
        toggleAppearance();

        setDevice('dark');
        setDevice('light');
        expect(mode()).toBe('dark');
    });

    it('also counts in other tabs that are open', () => {
        open('light');
        localStorage.setItem('appearance', 'dark');
        window.dispatchEvent(
            new StorageEvent('storage', { key: 'appearance' }),
        );

        expect(mode()).toBe('dark');
    });
});
