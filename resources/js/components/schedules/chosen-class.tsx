import { Link } from '@inertiajs/react';
import { CircleCheck, Pencil } from 'lucide-react';
import {
    ClassGroups,
    ClassLecturers,
    ClassPlace,
    ClassTime,
} from '@/components/schedules/class-parts';
import { Button } from '@/components/ui/button';
import { t, tn } from '@/lib/i18n';
import { show } from '@/routes/schedules';
import { edit } from '@/routes/schedules/classes';
import type { ClassRow } from '@/schedules/types';

/** One class, above its problems. */
export function ChosenClass({
    schedule,
    chosen,
}: {
    /** The id of its schedule. */
    schedule: number;
    chosen: ClassRow;
}) {
    const { id, code, course, kind, problems } = chosen;

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
                <h2
                    id="class"
                    className="min-w-0 text-lg font-semibold break-words"
                >
                    {code} {course}
                    <span className="block text-base font-normal text-muted-foreground">
                        {t(`schedules.kind_${kind}`)}
                    </span>
                </h2>
                <Button variant="secondary" asChild>
                    <Link href={edit([schedule, id])}>
                        <Pencil aria-hidden />
                        {t('classes.edit_this')}
                    </Link>
                </Button>
            </div>
            <div className="flex flex-wrap gap-x-10 gap-y-3 text-sm">
                <ClassTime {...chosen} />
                <ClassPlace {...chosen} />
                <ClassGroups {...chosen} />
                <ClassLecturers {...chosen} />
            </div>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                {problems !== null && (
                    <p
                        role="status"
                        className="flex items-center gap-2 font-medium"
                    >
                        {problems === 0 && (
                            <CircleCheck
                                className="size-5 shrink-0 text-primary"
                                aria-hidden
                            />
                        )}
                        {problems === 0
                            ? t('problems.none_here')
                            : tn('problems.count', problems)}
                    </p>
                )}
                <Link
                    href={show(schedule)}
                    className="text-sm underline underline-offset-4 pointer-coarse:py-2"
                >
                    {t('classes.all_problems')}
                </Link>
            </div>
        </div>
    );
}
