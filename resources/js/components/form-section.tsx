import { useId } from 'react';
import type { ReactNode } from 'react';

/** Fields that belong together. */
export function FormSection({
    title,
    note,
    children,
}: {
    title: string;
    note?: string;
    children: ReactNode;
}) {
    const id = useId();

    return (
        <fieldset aria-describedby={note && id} className="min-w-0 space-y-5">
            <legend className="mb-4">
                <h2 className="text-lg font-semibold">{title}</h2>
            </legend>
            {note && (
                <p id={id} className="-mt-3 text-sm text-muted-foreground">
                    {note}
                </p>
            )}
            {children}
        </fieldset>
    );
}
