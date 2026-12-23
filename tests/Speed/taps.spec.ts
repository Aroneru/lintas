import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { slowdown } from './phone.mjs';

/**
 * How long people wait until the screen reacts to a tap or a key on a
 * mid-range phone. This is what "Interaction to Next Paint" measures.
 * docs/spec.md asks for less than 200 ms.
 */
const LIMIT_MS = 200;

type Interaction = { what: string; ms: number };

declare global {
    interface Window {
        interactions: Map<number, Interaction>;
    }

    // TypeScript knows these since version 6.
    interface PerformanceEventTiming {
        readonly interactionId: number;
    }
    interface PerformanceObserverInit {
        durationThreshold?: number;
    }
}

/** The browser measures every tap and key itself, this only collects it. */
async function collect(page: Page) {
    await page.addInitScript(() => {
        window.interactions = new Map();
        new PerformanceObserver((list) => {
            for (const entry of list.getEntries() as PerformanceEventTiming[]) {
                const before = window.interactions.get(entry.interactionId);

                if (entry.interactionId && entry.duration > (before?.ms ?? 0)) {
                    const target = entry.target as HTMLElement | null;
                    const name =
                        target?.getAttribute('aria-label') ??
                        (target?.textContent || target?.id || '?');
                    window.interactions.set(entry.interactionId, {
                        what: `${entry.name} on ${name.trim().slice(0, 40)}`,
                        ms: entry.duration,
                    });
                }
            }
        }).observe({ type: 'event', durationThreshold: 16, buffered: true });
    });
}

async function slowest(page: Page): Promise<Interaction[]> {
    // The last one is only known after the screen was drawn again.
    await page.evaluate(
        () =>
            new Promise((done) =>
                requestAnimationFrame(() => setTimeout(done, 100)),
            ),
    );

    return page.evaluate(() =>
        [...window.interactions.values()].sort((a, b) => b.ms - a.ms),
    );
}

test('the screen reacts to taps and keys in time', async ({ page }) => {
    await collect(page);
    await page.route('**/tile.openstreetmap.org/**', (route) => route.abort());

    await page.goto('/login');
    await page.getByLabel('Email').fill('mahasiswa@example.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('password');
    await page.getByRole('button', { name: 'Masuk', exact: true }).tap();
    await page.waitForURL('/dashboard');

    const phone = await page.context().newCDPSession(page);
    await phone.send('Emulation.setCPUThrottlingRate', {
        rate: await slowdown(),
    });

    const openMenu = () =>
        page.getByRole('button', { name: 'Buka menu' }).tap();
    const menu = page.getByRole('dialog', { name: 'Menu utama' });

    await openMenu();
    await menu.getByRole('link', { name: 'Ruang' }).tap();
    await page.waitForURL('/rooms');
    await page.getByLabel('Cari kode ruang atau gedung').tap();
    await page.keyboard.type('sin-drm', { delay: 60 });
    await page.getByText('Saringan lain').tap();
    await page.getByRole('button', { name: 'Cari' }).tap();
    await page.waitForURL(/search=sin-drm/);

    // The campus with the most places: 774 buildings.
    await openMenu();
    await menu.getByRole('link', { name: 'Peta kampus' }).tap();
    const search = page.getByLabel('Cari gedung atau zona');
    await expect(page.getByText(/^\d+ gedung, \d+ zona/)).toBeVisible();
    await search.tap();
    await page.keyboard.type('graha wid', { delay: 60 });
    // The zone with this name comes first, then the building.
    await page
        .getByRole('link', { name: 'GWW Graha Widya Wisuda' })
        .last()
        .tap();
    // Of level 3, it's also in the list, before the tap has done anything.
    await expect(
        page.getByRole('heading', { level: 2, name: 'GWW Graha Widya Wisuda' }),
    ).toBeVisible();

    const interactions = await slowest(page);
    console.table(interactions.slice(0, 8));
    expect(interactions.length).toBeGreaterThan(15);
    expect(interactions[0].ms).toBeLessThan(LIMIT_MS);
});
