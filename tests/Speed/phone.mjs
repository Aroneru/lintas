import { chromium } from '@playwright/test';

/** Other computers use the Chrome they have, GitHub downloads Chromium. */
export const channel = process.env.CI ? undefined : 'chrome';

/**
 * How many times slower a mid-range phone is than this computer. Without this,
 * a fast computer would give better results than a slow one. The measurement
 * and the scale come from Lighthouse (Apache License 2.0):
 * https://github.com/GoogleChrome/lighthouse/blob/main/docs/throttling.md
 */
export async function slowdown() {
    const browser = await chromium.launch({ channel });
    const page = await browser.newPage();
    const scores = [];
    // Anything else that runs makes a score too low, so the best one counts.
    for (let i = 0; i < 5; i++) {
        scores.push(await page.evaluate(processorScore));
    }
    const score = Math.round(Math.max(...scores));
    await browser.close();

    const factor = Number(scale(score).toFixed(1));
    console.log(
        `This computer scores ${score}. A mid-range phone is ${factor} times slower.`,
    );

    return factor;
}

/** @param {number} score */
function scale(score) {
    if (score >= 1300) {
        return 3 + (score - 1300) / 233;
    }

    return score >= 800
        ? 2 + (score - 800) / 500
        : Math.max(1, 1 + (score - 150) / 650);
}

/** Runs in the browser. This has to stay the same as in Lighthouse. */
function processorScore() {
    /** @param {() => void} work */
    const perSecond = (work) => {
        const start = performance.now();
        let times = 0;
        while (times % 10 !== 0 || performance.now() - start < 500) {
            work();
            times++;
        }

        return times / ((performance.now() - start) / 1000);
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
    });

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
    });

    return (strings + copies) / 10 / 2;
}
