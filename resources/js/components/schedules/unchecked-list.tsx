import { t, tn } from '@/lib/i18n';
import type { Unchecked } from '@/schedules/types';

/** Without a room or a group, some problems can't be found. */
export function UncheckedList({
    unchecked,
    open,
}: {
    unchecked: Unchecked;
    open?: boolean;
}) {
    const missing = (
        ['time', 'room', 'size', 'groups', 'lecturers'] as const
    ).filter((what) => unchecked[what] > 0);

    return missing.length > 0 ? (
        <details open={open} className="text-sm">
            <summary className="w-fit cursor-pointer underline underline-offset-4 pointer-coarse:py-2">
                {t('schedules.unchecked')}
            </summary>
            <ul className="list-disc space-y-0.5 pt-1 pl-5">
                {missing.map((what) => (
                    <li key={what}>
                        {tn(`schedules.unchecked_${what}`, unchecked[what])}
                    </li>
                ))}
            </ul>
        </details>
    ) : null;
}
