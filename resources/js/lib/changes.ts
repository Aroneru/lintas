import { t } from '@/lib/i18n';

/** What happened to one value, such as "dari 40 menjadi 50". */
export function valueChange(before: string | null, after: string | null) {
    if (before === null) {
        return t('changes.filled', { new: after ?? '' });
    }

    return after === null
        ? t('changes.emptied', { old: before })
        : t('changes.changed', { old: before, new: after });
}

/** The same for a list. Only says what was added or removed. */
export function listChange(before: string[], after: string[]) {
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
