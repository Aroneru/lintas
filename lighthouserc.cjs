/**
 * How fast key pages have to open, from docs/spec.md. "npm run lighthouse"
 * uses this, see tests/Speed/lighthouse.mjs.
 *
 * The connection is slow 4G (tests/Speed/slow-4g.mjs) and the processor is as
 * slow as in a mid-range phone (tests/Speed/phone.mjs). So this is a lab
 * result. How it is for real people can only be measured with them.
 */
const limits = {
    'largest-contentful-paint': ['error', { maxNumericValue: 2500 }],
    'cumulative-layout-shift': ['error', { maxNumericValue: 0.1 }],
    'total-blocking-time': ['error', { maxNumericValue: 200 }],
    'categories:accessibility': ['error', { minScore: 1 }],
    // A page that doesn't start looks fast, so here the worst run counts.
    'errors-in-console': [
        'error',
        { minScore: 1, aggregationMethod: 'pessimistic' },
    ],
};

/**
 * The map page draws hundreds of buildings, and that blocks a phone for
 * longer than the other pages, so it has its own limit for now. README.md,
 * "Performance", says why. How fast the screen reacts to taps on the map is
 * measured anyway, with the limit from docs/spec.md: tests/Speed/taps.spec.ts.
 */
const mapLimits = {
    ...limits,
    'total-blocking-time': ['error', { maxNumericValue: 600 }],
};

// One run can be slow by accident, so the middle one counts.
const aggregationMethod = 'median';

module.exports = {
    ci: {
        collect: {
            url: (process.env.LIGHTHOUSE_URLS || '').split(' '),
            // lighthouse.mjs runs every page three times, one run at a time.
            numberOfRuns: 1,
            settings: {
                onlyCategories: ['performance', 'accessibility'],
                onlyAudits: ['errors-in-console'],
                // Really slow down, instead of calculating it.
                throttlingMethod: 'devtools',
                throttling: {
                    cpuSlowdownMultiplier: Number(
                        process.env.LIGHTHOUSE_SLOWDOWN ?? 4,
                    ),
                    // The connection is already slow.
                    requestLatencyMs: 0,
                    downloadThroughputKbps: 0,
                    uploadThroughputKbps: 0,
                },
                extraHeaders: process.env.LIGHTHOUSE_COOKIE
                    ? { Cookie: process.env.LIGHTHOUSE_COOKIE }
                    : undefined,
            },
        },
        assert: {
            assertMatrix: [
                {
                    matchingUrlPattern: '^(?!.*/map/)',
                    aggregationMethod,
                    assertions: limits,
                },
                {
                    matchingUrlPattern: '/map/',
                    aggregationMethod,
                    assertions: mapLimits,
                },
            ],
        },
        upload: {
            target: 'filesystem',
            outputDir: 'storage/framework/testing/lighthouse',
        },
    },
};
