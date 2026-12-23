import { CircleCheck } from 'lucide-react';
import type { ReactNode } from 'react';

/** Good news that belongs to a form, such as "link sent". */
export function StatusMessage({ children }: { children: ReactNode }) {
    return (
        <p
            role="status"
            className="flex items-start gap-2 rounded-md bg-accent px-3 py-2 text-sm text-accent-foreground"
        >
            <CircleCheck className="mt-0.5 size-4 shrink-0" aria-hidden />
            <span>{children}</span>
        </p>
    );
}
