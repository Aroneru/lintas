import { CircleAlert } from 'lucide-react';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

export default function InputError({
    message,
    className,
    ...props
}: Omit<ComponentProps<'p'>, 'children'> & { message?: string }) {
    return message ? (
        <p
            {...props}
            className={cn(
                'flex items-start gap-1.5 text-sm text-destructive',
                className,
            )}
        >
            <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden />
            <span>{message}</span>
        </p>
    ) : null;
}
