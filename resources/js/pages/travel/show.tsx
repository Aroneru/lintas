import { Head, Link } from '@inertiajs/react';
import { ArrowLeftRight } from 'lucide-react';
import { DataTable } from '@/components/data-table';
import { Notice } from '@/components/notice';
import { PageHeader } from '@/components/page-header';
import { ManualTimes } from '@/components/travel/manual-times';
import { Measurements } from '@/components/travel/measurements';
import { RouteView } from '@/components/travel/route-view';
import { TripForm } from '@/components/travel/trip-form';
import { TripSteps } from '@/components/travel/trip-steps';
import { Button } from '@/components/ui/button';
import { t, tn } from '@/lib/i18n';
import type { Tiles } from '@/map/types';
import { index, show } from '@/routes/travel';
import { peakHours } from '@/travel/peak-hours';
import { longPlaceName, placeName, placesOf } from '@/travel/places';
import type {
    Campus,
    Gap,
    Mode,
    Override,
    PeakHours,
    Route,
    Run,
    Trip,
} from '@/travel/types';

type Props = {
    campuses: Campus[];
    /** Zones. */
    from: number;
    to: number;
    /** Null when nobody knows, or when people can't go there on one day. */
    gap: { normal: Gap | null; peak: Gap | null };
    /** Every way to travel. Empty when there is nothing to know. */
    modes: { mode: Mode; normal: Trip | null; peak: Trip | null }[];
    peak_hours: PeakHours;
    /** Calculated once, not for this page. */
    routes: Route[];
    tiles: Tiles;
    /** Null for people who can't change them, and where nobody travels. */
    entered: { overrides: Override[]; runs: Run[] } | null;
};

export default function TravelTime({
    campuses,
    from,
    to,
    gap,
    modes,
    peak_hours,
    routes,
    tiles,
    entered,
}: Props) {
    const names = namesOf(campuses, from, to);
    const rush = peakHours(peak_hours);
    const usual = gap.normal?.trip.mode ?? 'ojol';

    return (
        <div className="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-6">
            <Head title={t('travel.pair', names.short)} />

            <PageHeader
                title={t('travel.pair', names.short)}
                description={t('travel.pair_long', names.long)}
            >
                {from !== to && (
                    <Button variant="secondary" asChild>
                        <Link href={show([to, from])}>
                            <ArrowLeftRight aria-hidden />
                            {t('travel.other_way')}
                        </Link>
                    </Button>
                )}
            </PageHeader>
            <TripForm campuses={campuses} from={from} to={to} />

            {gap.normal && gap.peak ? (
                <section className="space-y-4">
                    <h2 className="text-lg font-semibold">{t('travel.gap')}</h2>
                    <div className="grid gap-x-10 gap-y-8 sm:grid-cols-2">
                        <TripSteps
                            title={rush && t('travel.outside_peak')}
                            gap={gap.normal}
                            destination={names.short.to}
                        />
                        {rush && (
                            <TripSteps
                                title={t('travel.in_peak')}
                                gap={gap.peak}
                                destination={names.short.to}
                            />
                        )}
                    </div>
                    {rush && (
                        <p className="text-sm text-muted-foreground">
                            {t('travel.peak_hours', { hours: rush })}
                        </p>
                    )}
                </section>
            ) : modes.length > 0 ? (
                <Notice>{t('travel.missing_pair', names.short)}</Notice>
            ) : (
                <p>{t('travel.too_far', names.short)}</p>
            )}

            {routes.length > 0 && (
                <RouteView
                    routes={routes}
                    first={usual === 'walk' ? 'walk' : 'ride'}
                    from={names.short.from}
                    to={names.short.to}
                    tiles={tiles}
                />
            )}

            {modes.length > 0 && (
                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">
                        {t('travel.all_modes')}
                    </h2>
                    <p className="max-w-prose text-sm text-muted-foreground">
                        {t('travel.all_modes_note')}
                    </p>
                    <DataTable
                        caption={t('travel.all_modes')}
                        rows={modes}
                        rowKey={({ mode }) => mode}
                        columns={[
                            {
                                header: t('travel.mode'),
                                cell: ({ mode }) => t(`travel.mode_${mode}`),
                            },
                            {
                                header: t('travel.outside_peak'),
                                cell: ({ normal }) => <Time trip={normal} />,
                            },
                            ...(rush
                                ? [
                                      {
                                          header: t('travel.in_peak'),
                                          cell: ({
                                              peak,
                                          }: Props['modes'][number]) => (
                                              <Time trip={peak} />
                                          ),
                                      },
                                  ]
                                : []),
                        ]}
                    />
                    {modes.some(({ normal }) => normal?.other_way) && (
                        <p className="text-sm text-muted-foreground">
                            {t('travel.walk_other_way')}
                        </p>
                    )}
                </section>
            )}

            {entered && (
                <>
                    <ManualTimes
                        way={[from, to]}
                        overrides={entered.overrides}
                        usual={usual}
                        hasPeak={rush !== null}
                    />
                    <Measurements
                        way={[from, to]}
                        runs={entered.runs}
                        usual={usual}
                    />
                </>
            )}
        </div>
    );
}

function Time({ trip }: { trip: Trip | null }) {
    return trip === null ? (
        <span className="text-muted-foreground">{t('travel.missing')}</span>
    ) : (
        <span>
            {tn('travel.count_minutes', trip.minutes)}
            <span className="text-muted-foreground">
                , {t(`travel.origin_${trip.origin}`)}
                {trip.parts.some(({ kind }) => kind === 'peak') &&
                    `, ${t('travel.peak_estimated')}`}
            </span>
        </span>
    );
}

function namesOf(campuses: Campus[], from: number, to: number) {
    const places = placesOf(campuses);
    const start = places.find(({ id }) => id === from)!;
    const end = places.find(({ id }) => id === to)!;

    return {
        short: { from: placeName(start), to: placeName(end) },
        long: { from: longPlaceName(start), to: longPlaceName(end) },
    };
}

TravelTime.layout = ({ campuses, from, to }: Props) => ({
    breadcrumbs: [
        { title: t('travel.title'), href: index() },
        {
            title: t('travel.pair', namesOf(campuses, from, to).short),
            href: show([from, to]),
        },
    ],
});
