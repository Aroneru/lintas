import { t, tn } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { groupsInWords, timeInWords } from '@/schedules/words';
import type { ClassRow, DescribedClass } from '@/schedules/types';

/** Which class this is, for the first column of a table. */
export function ClassName({
    code,
    course,
    kind,
}: Pick<DescribedClass, 'code' | 'course' | 'kind'>) {
    return (
        <span className="min-w-0 break-words">
            <span className="font-medium">
                {code} {course}
            </span>
            <span className="block text-muted-foreground">
                {t(`schedules.kind_${kind}`)}
            </span>
        </span>
    );
}

/** Who has this class. */
export function ClassGroups({
    groups,
    size,
}: Pick<DescribedClass, 'groups' | 'size'>) {
    return (
        <span className="block min-w-0 text-balance break-words">
            {groupsInWords(groups)}
            {size !== null && (
                <span className="block text-muted-foreground">
                    {tn('schedules.count_students', size)}
                </span>
            )}
        </span>
    );
}

/** Who teaches this class. */
export function ClassLecturers({ lecturers }: Pick<ClassRow, 'lecturers'>) {
    return lecturers.length === 0 ? (
        <span className="text-muted-foreground">
            {t('classes.no_lecturer')}
        </span>
    ) : (
        <span className="min-w-0 break-words">
            {lecturers.map(({ name, weeks }, index) => (
                <span key={index} className="block">
                    {name}
                    {weeks !== null && (
                        <span className="text-muted-foreground">
                            {' '}
                            ({t('schedules.only_weeks', { weeks })})
                        </span>
                    )}
                </span>
            ))}
        </span>
    );
}

export function ClassTime({
    weeks,
    ...session
}: Pick<DescribedClass, 'day' | 'start' | 'minutes'> & {
    /** Such as "1–7", or null for a class that is there every week. */
    weeks: string | null;
}) {
    const time = timeInWords(session);

    return (
        <span className="min-w-0">
            {time ?? (
                <span className="text-muted-foreground">
                    {t('schedules.no_time')}
                </span>
            )}
            {weeks !== null && (
                <span className="block text-muted-foreground">
                    {t('schedules.only_weeks', { weeks })}
                </span>
            )}
        </span>
    );
}

export function ClassPlace({
    online,
    room,
    place,
    className,
}: Pick<DescribedClass, 'online' | 'room' | 'place'> & {
    className?: string;
}) {
    if (online) {
        return <span>{t('schedules.online')}</span>;
    }

    if (place === null) {
        return (
            <span className="text-muted-foreground">
                {t('schedules.no_room')}
            </span>
        );
    }

    return (
        <span className={cn('min-w-0', className)}>
            {room === null ? (
                t('schedules.field')
            ) : (
                <span className="plate">{room}</span>
            )}
            <span className="block text-muted-foreground">{place}</span>
        </span>
    );
}
