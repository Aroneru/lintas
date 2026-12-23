import { useEffect, useEffectEvent } from 'react';
import type { RefObject } from 'react';

/**
 * For a part of the page that takes the place of another one. The button that
 * opened it is gone, so focus moves to the new part. `arriving` says whether
 * that is wanted: not on page load, and not after a click on the map.
 */
export function useArrive(
    arriving: RefObject<boolean>,
    target: () => HTMLElement | null,
): void {
    const find = useEffectEvent(target);

    useEffect(() => {
        if (arriving.current) {
            arriving.current = false;
            find()?.focus();
            // On a phone the map is above the list and may be out of sight.
            document
                .getElementById('campus-map')
                ?.scrollIntoView({ block: 'nearest' });
        }
    }, [arriving]);
}
