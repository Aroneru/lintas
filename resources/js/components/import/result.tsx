import { DataTable } from '@/components/data-table';
import { number } from '@/lib/format';
import { t } from '@/lib/i18n';

type Mistake = {
    /** The row in Excel. */
    line: number;
    /** What the row is about. */
    code: string;
    column: string;
    message: string;
};

/** What is wrong in a file, cell by cell. */
export function Mistakes({
    errors,
    wrong,
    code: codeHeader,
    codeClassName,
}: {
    errors: Mistake[];
    /** How many rows are wrong. The list stops after a while. */
    wrong: number;
    /** What the code of a row is, such as "Kode ruang". */
    code: string;
    codeClassName?: string;
}) {
    const rows = new Set(errors.map(({ line }) => line)).size;

    return (
        <div className="space-y-2">
            <DataTable
                caption={t('import.problem')}
                rows={errors}
                rowKey={({ line, column }) => `${line} ${column}`}
                columns={[
                    {
                        header: t('import.row'),
                        cell: ({ line }) => <Line number={line} />,
                    },
                    {
                        header: codeHeader,
                        cell: ({ code }) =>
                            code && (
                                <span className={codeClassName}>{code}</span>
                            ),
                    },
                    {
                        header: t('import.column'),
                        cell: ({ column }) => column,
                    },
                    {
                        header: t('import.problem'),
                        cell: ({ message }) => (
                            <span className="min-w-0 break-words">
                                {message}
                            </span>
                        ),
                    },
                ]}
            />
            <More count={wrong - rows} />
        </div>
    );
}

/** The number of a row, as the first column of a table. */
export function Line({ number: line }: { number: number }) {
    return (
        <span className="font-medium tabular-nums">
            {/* On a phone the headings are gone. */}
            <span className="@2xl:hidden">{t('import.row')} </span>
            {line}
        </span>
    );
}

export function UnusedColumns({ columns }: { columns: string[] }) {
    return columns.length > 0 ? (
        <p className="text-sm break-words text-muted-foreground">
            {t('import.unused_columns', { columns: columns.join(', ') })}
        </p>
    ) : null;
}

/** The server only sends the first part of a long list. */
export function More({ count }: { count: number }) {
    return count > 0 ? (
        <p className="text-sm text-muted-foreground">
            {t('import.more', { count: number(count) })}
        </p>
    ) : null;
}
