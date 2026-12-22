import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/** A page that comes sooner needs no bar. */
const DELAY_MS = 250;

type State =
    | { name: 'idle' | 'loading' | 'done' }
    | { name: 'sending'; share: number };

/**
 * A thin bar at the top while the next page loads. Inertia has one too, but it
 * also runs, hidden, while data loads in the background, and each step makes
 * the browser measure the whole page again. This one moves with CSS alone.
 */
export function LoadingBar() {
    const [state, setState] = useState<State>({ name: 'idle' });

    useEffect(() => {
        // Start and finish share this object, so the bar ends with its own page.
        let visit: object | undefined;
        let timer: number | undefined;

        const stopStart = router.on('start', (event) => {
            if (!event.detail.visit.showProgress) {
                return;
            }

            visit = event.detail.visit;
            clearTimeout(timer);
            timer = window.setTimeout(
                () => setState({ name: 'loading' }),
                DELAY_MS,
            );
        });
        // Only uploads know how much is sent.
        const stopProgress = router.on('progress', (event) => {
            const percentage = event.detail.progress?.percentage;

            if (visit && percentage) {
                setState((current) =>
                    current.name === 'loading' || current.name === 'sending'
                        ? { name: 'sending', share: percentage / 100 }
                        : current,
                );
            }
        });
        const stopFinish = router.on('finish', (event) => {
            if (event.detail.visit !== visit) {
                return;
            }

            visit = undefined;
            clearTimeout(timer);
            setState((current) =>
                current.name === 'idle' ? current : { name: 'done' },
            );
        });

        return () => {
            stopStart();
            stopProgress();
            stopFinish();
            clearTimeout(timer);
        };
    }, []);

    return (
        <div
            aria-hidden="true"
            className="loading-bar"
            data-state={state.name}
            style={
                state.name === 'sending'
                    ? { transform: `scaleX(${state.share})` }
                    : undefined
            }
        />
    );
}
