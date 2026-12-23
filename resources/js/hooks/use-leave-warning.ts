import { router } from '@inertiajs/react';
import { useEffect } from 'react';

/** Asks before someone leaves the page with work that isn't saved. */
export function useLeaveWarning(unsaved: boolean, question: string): void {
    useEffect(() => {
        if (!unsaved) {
            return;
        }

        const warn = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', warn);

        const stop = router.on('before', ({ detail: { visit } }) => {
            const leaves =
                visit.method === 'get' &&
                !visit.prefetch &&
                visit.only.length === 0;

            return !leaves || window.confirm(question);
        });

        return () => {
            window.removeEventListener('beforeunload', warn);
            stop();
        };
    }, [unsaved, question]);
}
