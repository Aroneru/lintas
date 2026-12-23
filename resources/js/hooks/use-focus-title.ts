import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';

/** The page that was shown last, also when it had another layout. */
let shown: string | null = null;

/**
 * Opening another page doesn't load a new document, so focus would stay on
 * the link, or nowhere when the link is gone. People who use the keyboard or a
 * screen reader go on at the title of the new page instead.
 */
export function useFocusTitle(): void {
    const { component } = usePage();

    useEffect(() => {
        const opened = shown !== null && shown !== component;
        shown = component;
        const main = document.querySelector('main');

        // A page can choose a better place itself, such as the first field.
        if (opened && main && !main.contains(document.activeElement)) {
            main.querySelector<HTMLElement>('h1')?.focus({
                preventScroll: true,
            });
        }
    }, [component]);
}
