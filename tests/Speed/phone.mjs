import { chromium } from '@playwright/test';

/** Other computers use the Chrome they have, GitHub downloads Chromium. */
export const channel = process.env.CI ? undefined : 'chrome';

/**
 * The processor of a mid-range phone, on Lighthouse's scale. By default,
 * Lighthouse slows a fast desktop computer down 4 times to play such a phone,
 * and such a computer scores 1,500 to 2,000. The measurement and the scale
 * come from Lighthouse (Apache License 2.0):
 * https://github.com/GoogleChrome/lighthouse/blob/main/docs/throttling.md
 */
const PHONE_SCORE = 1750 / 4;

/**
 * How many times slower the phone is than a computer with this score. It is
 * the same phone on every computer. Lighthouse's calculator would give a
 * faster computer a slower phone, so results would depend on which computer
 * GitHub lends.
 *
 * @param {number} score
 */
export function phoneSlowdown(score) {
    return Math.max(1, Number((score / PHONE_SCORE).toFixed(1)));
}

/** @param {number[]} values */
export function middle(values) {
    const sorted = values.toSorted((a, b) => a - b);
    const half = Math.floor(sorted.length / 2);

    return sorted.length % 2
        ? sorted[half]
        : (sorted[half - 1] + sorted[half]) / 2;
}

/**
 * How many times slower the phone is than this computer, measured in the
 * browser that the test of taps uses. Without this, a fast computer would give
 * better results than a slow one. Lighthouse measures in its own browser, see
 * lighthouse.mjs.
 */
export async function slowdown() {
    const browser = await chromium.launch({ channel });
    const page = await browser.newPage();
    const scores = [];
    for (let i = 0; i < 5; i++) {
        scores.push(await page.evaluate(processorScore));
    }
    await browser.close();

    // Anything else that runs makes one score too low, and a computer can be
    // fast for a moment, so the middle one counts.
    const score = Math.round(middle(scores));
    const factor = phoneSlowdown(score);
    console.log(
        `This computer scores ${score}. The phone is ${factor} times slower.`,
    );

    return factor;
}

/**
 * Runs in the browser. This has to stay the same as computeBenchmarkIndex in
 * Lighthouse 13 (core/lib/page-functions.js).
 */
function processorScore() {
    /**
     * @param {() => void} work
     * @param {number} every How often it looks at the clock
     */
    const perSecond = (work, every) => {
        const start = performance.now();
        let times = 0;
        while (times % every !== 0 || performance.now() - start < 500) {
            work();
            times++;
        }

        return Math.round(times / 10 / ((performance.now() - start) / 1000));
    };

    // Work for the part that cleans up memory.
    const strings = perSecond(() => {
        let text = '';
        for (let i = 0; i < 10_000; i++) {
            text += 'a';
        }
        if (text.length === 1) {
            throw new Error('Never happens, but the loop has to stay.');
        }
    }, 1);

    // Work without new memory.
    /** @type {number[]} */
    const one = [];
    /** @type {number[]} */
    const other = [];
    for (let i = 0; i < 100_000; i++) {
        one[i] = other[i] = i;
    }
    let back = false;
    const copies = perSecond(() => {
        const from = back ? other : one;
        const to = back ? one : other;
        for (let i = 0; i < from.length; i++) {
            to[i] = from[i];
        }
        back = !back;
    }, 10);

    return (strings + copies) / 2;
}
