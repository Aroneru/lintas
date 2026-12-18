import { TriangleAlert } from 'lucide-react';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

/** Something people should know before they go on. */
export function Notice({
    className,
    children,
    ...props
}: ComponentProps<'div'>) {
    return (
        <div
            {...props}
            className={cn(
                'flex items-start gap-2 rounded-md border border-warning-border bg-warning px-3 py-2 text-sm text-warning-foreground',
                className,
            )}
        >
            <TriangleAlert className="mt-0.5 size-4 shrink-0" aria-hidden />
            <div className="min-w-0 break-words">{children}</div>
        </div>
    );
}
