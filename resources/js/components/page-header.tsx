import type { ReactNode } from 'react';

/** The title of a page, with what you can do there next to it. */
export function PageHeader({
    title,
    description,
    children,
}: {
    title: ReactNode;
    description?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <div className="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
            <div className="max-w-prose min-w-0 space-y-1">
                <h1 tabIndex={-1} className="text-2xl font-semibold">
                    {title}
                </h1>
                {description && (
                    <p className="text-muted-foreground">{description}</p>
                )}
            </div>
            {children && (
                <div className="flex flex-wrap items-center gap-2">
                    {children}
                </div>
            )}
        </div>
    );
}
