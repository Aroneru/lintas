import { useLayoutEffect, useRef } from 'react';
import type { ComponentProps } from 'react';

/**
 * The browser's own <dialog>, open for as long as this is on the page. The
 * browser keeps focus inside, closes it with Escape, makes the page behind it
 * unreachable and gives focus back afterwards.
 *
 * Don't use autoFocus inside: React would focus the field before the dialog
 * is open, and the browser couldn't give focus back. The first field or
 * button gets focus by itself.
 */
export function Modal({
    onClose,
    ...props
}: Omit<ComponentProps<'dialog'>, 'ref' | 'onClose'> & {
    onClose: () => void;
}) {
    const dialog = useRef<HTMLDialogElement>(null);

    useLayoutEffect(() => {
        const element = dialog.current;
        element?.showModal();

        return () => {
            // The browser gives focus back when the dialog closes, but not
            // when it is taken off the page while still open.
            element?.close();

            // The button that opened it may be gone, for example after
            // deleting its row. Then go on at the title of the page.
            const focused = document.activeElement;

            if (focused === document.body || element?.contains(focused)) {
                document
                    .querySelector<HTMLElement>('main h1')
                    ?.focus({ preventScroll: true });
            }
        };
    }, []);

    return (
        <dialog
            ref={dialog}
            onClose={(event) => {
                // The event comes a moment later. By then React may have
                // opened the dialog again, which it does in development.
                if (!event.currentTarget.open) {
                    onClose();
                }
            }}
            {...props}
        />
    );
}
