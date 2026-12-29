import { Link } from '@inertiajs/react';
import { t, tn } from '@/lib/i18n';
import { index as classes } from '@/routes/schedules/classes';
import { NEEDED } from '@/schedules/types';
import type { Unchecked } from '@/schedules/types';

/** Without a room or a group, some problems can't be found. */
export function UncheckedList({
    unchecked,
    schedule,
    open,
}: {
    unchecked: Unchecked;
    /** For links to those classes. A file has none yet. */
    schedule?: number;
    open?: boolean;
}) {
    const missing = NEEDED.filter((needed) => unchecked[needed] > 0);

    return missing.length > 0 ? (
        <details open={open} className="text-sm">
            <summary className="w-fit cursor-pointer underline underline-offset-4 pointer-coarse:py-2">
                {t('schedules.unchecked')}
            </summary>
            <ul className="list-disc space-y-0.5 pt-1 pl-5">
                {missing.map((needed) => {
                    const text = tn(
                        `schedules.unchecked_${needed}`,
                        unchecked[needed],
                    );

                    return (
                        <li key={needed}>
                            {schedule === undefined ? (
                                text
                            ) : (
                                <Link
                                    href={classes(schedule, {
                                        query: { without: needed },
                                    })}
                                    className="inline-block underline underline-offset-4 pointer-coarse:py-2"
                                >
                                    {text}
                                </Link>
                            )}
                        </li>
                    );
                })}
            </ul>
        </details>
    ) : null;
}
