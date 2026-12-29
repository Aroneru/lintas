import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

/**
 * For a page that shows what the server found in a file. Every answer brings
 * a new `file`, and the button that asked for it is often gone by then. So
 * focus moves to the answer: the heading of the result, or the field for
 * another file. The forms themselves take care of mistakes in their fields.
 */
export function useAnswer(file: object | null) {
    const { errors } = usePage().props;
    const inField = Object.keys(errors).some((name) => name !== 'fingerprint');
    const sent = useRef(false);
    const heading = useRef<HTMLHeadingElement>(null);
    const input = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (sent.current) {
            sent.current = false;
            if (!inField) {
                (heading.current ?? input.current)?.focus();
            }
        }
    }, [file, inField]);

    return {
        heading,
        input,
        /** For every form of the page. */
        form: {
            options: { preserveState: true, preserveScroll: true },
            onStart: () => {
                sent.current = true;
            },
        },
    };
}
