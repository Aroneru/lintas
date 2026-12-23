import { shortName } from '@/lib/campus';
import { t } from '@/lib/i18n';

/** The code of a room. Invented rooms always say what they are. */
export function RoomCode({
    code,
    synthetic,
}: {
    code: string;
    synthetic: boolean;
}) {
    return (
        <span className="inline-flex flex-wrap items-baseline gap-x-2">
            <span className="plate">{code}</span>{' '}
            {synthetic && (
                <span className="text-sm font-normal text-muted-foreground">
                    {t('rooms.synthetic')}
                </span>
            )}
        </span>
    );
}

/** Where a room is, for a table. */
export function RoomPlace({
    building,
    campus,
    floor,
}: {
    building: string;
    campus: string;
    floor: number;
}) {
    return (
        <span className="min-w-0">
            {building}
            <span className="block text-muted-foreground">
                {t('rooms.place', { campus: shortName(campus), floor })}
            </span>
        </span>
    );
}

/** For pages that show invented rooms. */
export function SyntheticNote() {
    return (
        <p className="rounded-md border border-warning-border bg-warning px-3 py-2 text-sm text-warning-foreground">
            {t('rooms.synthetic_note')}
        </p>
    );
}
