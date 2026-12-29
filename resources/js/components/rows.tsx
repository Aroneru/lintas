import { useFormContext } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';

type RowField = { name: string; error: string | undefined };

const NO_ERRORS: Partial<Record<string, string>> = {};

/**
 * A list in a form, with as many rows as someone needs:
 *
 *     <Rows name="lecturers" rows={lecturers} title={…} add={…}>
 *         {(row, field) => <Input name={field('weeks').name} … />}
 *     </Rows>
 *
 * There `field('weeks')` is about "lecturers[1][weeks]" in the second row. For
 * a list of plain texts, `field()` is about "groups[1]".
 */
export function Rows<Row>({
    name,
    rows,
    title,
    add,
    className = 'min-w-0 flex-1',
    children,
}: {
    /** Under which the server gets the list. */
    name: string;
    /** What the form starts with. */
    rows: Row[];
    /** What to call a row, such as "Dosen 2". */
    title: (number: number) => string;
    /** The text of the button that adds one. */
    add: string;
    /** Of the part with the fields, next to the button that removes the row. */
    className?: string;
    /** The row is undefined if someone just added it. */
    children: (
        row: Row | undefined,
        field: (key?: string) => RowField,
        title: string,
    ) => ReactNode;
}) {
    const errors = useFormContext()?.errors ?? NO_ERRORS;
    const [list, setList] = useState<{ key: number; row?: Row }[]>(() =>
        rows.map((row, key) => ({ key, row })),
    );
    // The server gave its messages to the rows as they were at that moment.
    // They stay with them, also when a row gets another number.
    const [checked, setChecked] = useState({ errors, list });
    if (checked.errors !== errors) {
        setChecked({ errors, list });
    }

    const nextKey = useRef(rows.length);
    const box = useRef<HTMLDivElement>(null);
    const addButton = useRef<HTMLButtonElement>(null);

    // Inertia notices what people type, but not that a row came or went.
    // Without this, they could leave the page without being asked.
    useEffect(() => {
        box.current?.dispatchEvent(new Event('change', { bubbles: true }));
    }, [list]);

    const remove = (removed: number) => {
        setList(list.filter(({ key }) => key !== removed));
        addButton.current?.focus();
    };

    return (
        <div ref={box} className="grid gap-5 sm:gap-4">
            {list.map(({ key, row }, place) => {
                const rowTitle = title(place + 1);
                const checkedAs = checked.list.findIndex(
                    (row) => row.key === key,
                );
                const field = (part?: string): RowField =>
                    part === undefined
                        ? {
                              name: `${name}[${place}]`,
                              error: errors[`${name}.${checkedAs}`],
                          }
                        : {
                              name: `${name}[${place}][${part}]`,
                              error: errors[`${name}.${checkedAs}.${part}`],
                          };

                return (
                    <div
                        key={key}
                        role="group"
                        aria-label={rowTitle}
                        className="flex items-start gap-3"
                    >
                        <div className={className}>
                            {children(row, field, rowTitle)}
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label={`${t('common.delete')} ${rowTitle}`}
                            onClick={() => remove(key)}
                            // Next to the field, below its label.
                            className="mt-6.5"
                        >
                            <Trash2 aria-hidden />
                        </Button>
                    </div>
                );
            })}
            <InputError message={errors[name]} />
            <Button
                ref={addButton}
                type="button"
                variant="outline"
                onClick={() =>
                    // Never the key of a row that was here before.
                    setList([...list, { key: nextKey.current++ }])
                }
                className="w-fit"
            >
                <Plus aria-hidden />
                {add}
            </Button>
        </div>
    );
}
