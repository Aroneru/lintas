import type { ReactNode } from 'react';

/** Names and values, such as "Jumlah lantai: 2". Rows without a value are left out. */
export function Facts({
    rows,
}: {
    rows: { label: string; value: ReactNode }[];
}) {
    return (
        <dl className="@container divide-y text-sm">
            {rows
                .filter(({ value }) => value !== null && value !== undefined)
                .map(({ label, value }) => (
                    <div
                        key={label}
                        className="py-2 @lg:grid @lg:grid-cols-[12rem_minmax(0,1fr)] @lg:gap-4"
                    >
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd className="break-words">{value}</dd>
                    </div>
                ))}
        </dl>
    );
}
