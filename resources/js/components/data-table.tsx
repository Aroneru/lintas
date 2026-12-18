import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type Column<Row> = {
    header: string;
    cell: (row: Row) => ReactNode;
    /** For a column of buttons: the heading is only for screen readers. */
    hideHeader?: boolean;
    align?: 'right';
};

/**
 * A table that turns into a list of blocks when there is too little room for
 * its columns, for example on a phone. The first column names the row.
 *
 * The roles look superfluous, but some browsers forget that something is a
 * table once its display changes.
 */
export function DataTable<Row>({
    caption,
    columns,
    rows,
    rowKey,
}: {
    caption: string;
    columns: Column<Row>[];
    rows: Row[];
    rowKey: (row: Row) => string | number;
}) {
    return (
        <div className="@container">
            <table
                role="table"
                className="w-full border-y text-sm @max-2xl:block"
            >
                <caption className="sr-only">{caption}</caption>
                <thead role="rowgroup" className="@max-2xl:hidden">
                    <tr role="row" className="border-b text-left">
                        {columns.map((column) => (
                            <th
                                key={column.header}
                                role="columnheader"
                                scope="col"
                                className={cn(
                                    'px-3 py-2 font-medium text-muted-foreground first:pl-0 last:pr-0',
                                    column.align === 'right' && 'text-right',
                                )}
                            >
                                <span
                                    className={cn(
                                        column.hideHeader && 'sr-only',
                                    )}
                                >
                                    {column.header}
                                </span>
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody role="rowgroup" className="@max-2xl:block">
                    {rows.map((row) => (
                        <tr
                            key={rowKey(row)}
                            role="row"
                            className="border-b last:border-b-0 @max-2xl:block @max-2xl:py-3"
                        >
                            {columns.map((column, index) =>
                                index === 0 ? (
                                    <th
                                        key={column.header}
                                        role="rowheader"
                                        scope="row"
                                        className="py-2.5 pr-3 text-left font-normal @max-2xl:block @max-2xl:p-0 @max-2xl:text-base"
                                    >
                                        {column.cell(row)}
                                    </th>
                                ) : (
                                    <td
                                        key={column.header}
                                        role="cell"
                                        data-label={
                                            column.hideHeader
                                                ? undefined
                                                : `${column.header}:`
                                        }
                                        className={cn(
                                            'px-3 py-2.5 last:pr-0 @max-2xl:mt-1 @max-2xl:flex @max-2xl:flex-wrap @max-2xl:gap-x-1.5 @max-2xl:p-0 @max-2xl:empty:hidden',
                                            '@max-2xl:data-label:before:text-muted-foreground @max-2xl:data-label:before:content-[attr(data-label)]',
                                            column.align === 'right' &&
                                                'text-right tabular-nums @max-2xl:text-left',
                                        )}
                                    >
                                        {column.cell(row)}
                                    </td>
                                ),
                            )}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
