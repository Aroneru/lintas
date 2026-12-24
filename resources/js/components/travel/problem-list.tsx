import { Link } from '@inertiajs/react';
import { Notice } from '@/components/notice';
import { list } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { show } from '@/routes/travel';
import { placeName } from '@/travel/places';
import type { Place } from '@/travel/places';
import type { Problems } from '@/travel/types';

/** Travel times that nobody knows, or that may be wrong by now. */
export function ProblemList({
    places,
    problems: { missing, outdated },
}: {
    places: Place[];
    problems: Problems;
}) {
    const nameOf = (id: number) =>
        placeName(places.find((place) => place.id === id)!);

    return (
        <>
            {missing.length > 0 && (
                <Notice>
                    <p className="font-medium">
                        {tn('travel.count_missing', missing.length)}
                    </p>
                    <p>{t('travel.missing_why')}</p>
                    <details>
                        <summary className="w-fit cursor-pointer underline underline-offset-4 pointer-coarse:py-2">
                            {t('travel.show_missing')}
                        </summary>
                        <ul className="flex flex-wrap gap-x-5 gap-y-1 pt-1">
                            {missing.map(([from, to]) => (
                                <li key={`${from}-${to}`}>
                                    <Link
                                        href={show([from, to])}
                                        className="inline-block underline underline-offset-4 pointer-coarse:py-2"
                                    >
                                        {t('travel.pair', {
                                            from: nameOf(from),
                                            to: nameOf(to),
                                        })}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </details>
                </Notice>
            )}
            {outdated.length > 0 && (
                <Notice>
                    <p className="font-medium">
                        {tn('travel.count_outdated', outdated.length)}
                    </p>
                    <p>
                        {t('travel.outdated_why', {
                            places: list(outdated.map(nameOf)),
                        })}{' '}
                        <code className="font-semibold">
                            php artisan lintas:travel-times
                        </code>
                    </p>
                </Notice>
            )}
        </>
    );
}
