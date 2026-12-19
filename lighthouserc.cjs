/**
 * How fast key pages have to open, from docs/spec.md. "npm run lighthouse"
 * uses this, see tests/Speed/lighthouse.mjs.
 *
 * Lighthouse imitates a mid-range phone on slow 4G: 1.6 Mbps, 150 ms for a
 * round trip, and a slower processor, see tests/Speed/phone.mjs. So this is a
 * lab result. How it is for real people can only be measured with them.
 */
module.exports = {
    ci: {
        collect: {
            url: (process.env.LIGHTHOUSE_URLS || '').split(' '),
            numberOfRuns: 3,
            settings: {
                onlyCategories: ['performance', 'accessibility'],
                throttling: {
                    cpuSlowdownMultiplier: Number(
                        process.env.LIGHTHOUSE_SLOWDOWN ?? 4,
                    ),
                },
                extraHeaders: process.env.LIGHTHOUSE_COOKIE
                    ? { Cookie: process.env.LIGHTHOUSE_COOKIE }
                    : undefined,
                // OpenStreetMap's tiles aren't there for automatic tests.
                blockedUrlPatterns: ['*tile.openstreetmap.org*'],
            },
        },
        assert: {
            // One run can be slow by accident, so the middle one counts.
            aggregationMethod: 'median',
            assertions: {
                'largest-contentful-paint': [
                    'error',
                    { maxNumericValue: 2500 },
                ],
                'cumulative-layout-shift': ['error', { maxNumericValue: 0.1 }],
                'total-blocking-time': ['error', { maxNumericValue: 200 }],
                'categories:accessibility': ['error', { minScore: 1 }],
            },
        },
        upload: {
            target: 'filesystem',
            outputDir: 'storage/framework/testing/lighthouse',
        },
    },
};
