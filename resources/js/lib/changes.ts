import { t } from '@/lib/i18n';
import type { MessageKey } from '@/lib/i18n';

/** One value that is different, as the server sends it. */
export type Change = { field: string; old: unknown; new: unknown };

/** What a field is called, and how to write its values for people. */
export type Field = {
    label: MessageKey;
    write: (value: unknown) => string | string[];
};

/** A field whose values have the type that `write` expects. */
export const field = <Value>(
    label: MessageKey,
    write: (value: Value) => string | string[],
): Field => ({ label, write: (value) => write(value as Value) });

/** For values that can be shown as they are. */
export const asIs = (value: string) => value;

type Line = { label: string; text: string };

/** Such as "Kapasitas" and "dari 40 menjadi 50", in the order of the fields. */
export const changesInWords = (
    fields: Record<string, Field>,
    changes: Change[],
): Line[] =>
    lines(fields, changes, (change, write) => {
        const before = change.old === null ? null : write(change.old);
        const after = change.new === null ? null : write(change.new);

        return Array.isArray(before ?? after)
            ? listChange([before ?? []].flat(), [after ?? []].flat())
            : valueChange(before as string | null, after as string | null);
    });

/** For something that was added or deleted: only the values. */
export const valuesInWords = (
    fields: Record<string, Field>,
    changes: Change[],
): Line[] =>
    lines(fields, changes, (change, write) =>
        [write(change.new ?? change.old)].flat().join(', '),
    ).filter(({ text }) => text !== '');

/** Fields without a name of their own still show up, at the end. */
function lines(
    fields: Record<string, Field>,
    changes: Change[],
    text: (change: Change, write: Field['write']) => string,
): Line[] {
    const order = Object.keys(fields);
    const place = ({ field }: Change) =>
        order.includes(field) ? order.indexOf(field) : order.length;

    return changes
        .toSorted((a, b) => place(a) - place(b))
        .map((change) => {
            const known = fields[change.field];

            return {
                label: known ? t(known.label) : change.field,
                text: text(change, known?.write ?? String),
            };
        });
}

function valueChange(before: string | null, after: string | null): string {
    if (before === null) {
        return t('changes.filled', { new: after ?? '' });
    }

    return after === null
        ? t('changes.emptied', { old: before })
        : t('changes.changed', { old: before, new: after });
}

/** Only says what was added or removed. */
function listChange(before: string[], after: string[]): string {
    const added = after.filter((item) => !before.includes(item));
    const removed = before.filter((item) => !after.includes(item));

    return [
        added.length > 0 && t('changes.added', { items: added.join(', ') }),
        removed.length > 0 &&
            t('changes.removed', { items: removed.join(', ') }),
    ]
        .filter(Boolean)
        .join('; ');
}
