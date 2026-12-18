import { router } from '@inertiajs/react';
import type { ReactNode } from 'react';

/**
 * A search whose filters end up in the address, so it can be bookmarked and
 * shared. Inertia's own form would also put the empty ones there.
 */
export function SearchForm({
    action,
    className,
    children,
}: {
    action: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        <search>
            <form
                action={action}
                className={className}
                onSubmit={(event) => {
                    event.preventDefault();
                    const filled = [
                        ...new FormData(event.currentTarget),
                    ].filter(([, value]) => value !== '');
                    // What was typed and where the focus is stay as they are.
                    router.get(action, Object.fromEntries(filled), {
                        preserveState: true,
                    });
                }}
            >
                {children}
            </form>
        </search>
    );
}
