import { Head, Link, router, usePage } from '@inertiajs/react';
import { Download, SlidersHorizontal } from 'lucide-react';
import type { MouseEvent } from 'react';
import { PageHeader } from '@/components/page-header';
import { GapLegend } from '@/components/travel/gap-legend';
import { GapTable } from '@/components/travel/gap-table';
import { ProblemList } from '@/components/travel/problem-list';
import { TripForm } from '@/components/travel/trip-form';
import { Button } from '@/components/ui/button';
import { shortName } from '@/lib/campus';
import { list } from '@/lib/format';
import { t } from '@/lib/i18n';
import { data, index } from '@/routes/travel';
import { edit as editSettings } from '@/routes/travel/settings';
import { peakHours } from '@/travel/peak-hours';
import { placesOf } from '@/travel/places';
import type { Campus, PeakHours, Problems, Table } from '@/travel/types';

type Props = {
    campuses: Campus[];
    tables: Table[];
    /** Whether the tables show peak hours. */
    peak: boolean;
    peak_hours: PeakHours;
    /** Days in words, or null if nobody has calculated routes yet. */
    calculated: { date: string; map_date: string | null } | null;
    /** Null for people who can't do anything about them. */
    problems: Problems | null;
};

export default function TravelTimes({
    campuses,
    tables,
    peak,
    peak_hours,
    calculated,
    problems,
}: Props) {
    const { can } = usePage().props.auth;
    const rush = peakHours(peak_hours);
    const inTable = (campus: Campus) =>
        tables.some(({ region }) => region === campus.region);
    const others = campuses.filter((campus) => !inTable(campus));

    return (
        <div className="mx-auto w-full max-w-6xl space-y-6 p-4 sm:p-6">
            <Head title={t('travel.title')} />

            <PageHeader
                title={t('travel.title')}
                description={t('travel.intro')}
            >
                {can.manageTravel && (
                    <Button variant="secondary" asChild>
                        <Link href={editSettings()}>
                            <SlidersHorizontal aria-hidden />
                            {t('travel.settings')}
                        </Link>
                    </Button>
                )}
            </PageHeader>
            <TripForm campuses={campuses} />
            {problems && (
                <ProblemList places={placesOf(campuses)} problems={problems} />
            )}

            <section className="space-y-4" aria-labelledby="all">
                <h2 id="all" className="text-lg font-semibold">
                    {t('travel.table')}
                </h2>
                {rush && (
                    <div className="space-y-1.5">
                        <PeriodOfDay peak={peak} />
                        <p className="text-sm text-muted-foreground">
                            {t('travel.peak_hours', { hours: rush })}
                        </p>
                    </div>
                )}
                <GapLegend />
                <div className="space-y-2">
                    <p
                        id="how-to-read"
                        className="text-sm text-muted-foreground"
                    >
                        {t('travel.table_hint')}
                    </p>
                    {tables.map((table) => (
                        <GapTable
                            key={table.region}
                            campuses={campuses.filter(
                                ({ region }) => region === table.region,
                            )}
                            cells={rush && peak ? table.peak : table.normal}
                            labelledBy="all"
                            describedBy="how-to-read"
                        />
                    ))}
                    {others.length > 0 && (
                        <p className="text-sm text-muted-foreground">
                            {t('travel.without_table', {
                                places: list(
                                    others.map(({ name }) => shortName(name)),
                                ),
                            })}
                        </p>
                    )}
                </div>
            </section>

            <footer className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-t pt-4 text-sm text-muted-foreground">
                <p className="max-w-prose">
                    {calculated &&
                        `${t('travel.calculated', { date: calculated.date })} `}
                    {calculated?.map_date &&
                        `${t('travel.map_date', { date: calculated.map_date })} `}
                    {t('travel.download_note')}{' '}
                    <a
                        href="https://www.openstreetmap.org/copyright"
                        rel="noreferrer"
                        className="underline underline-offset-4"
                    >
                        © OpenStreetMap contributors
                    </a>
                </p>
                <Button variant="outline" size="sm" asChild>
                    <a href={data.url()} download>
                        <Download aria-hidden />
                        {t('travel.download')}
                    </a>
                </Button>
            </footer>
        </div>
    );
}

/**
 * Both tables are in the page already, so this changes the address without
 * asking the server. As links they also work before the scripts have arrived.
 */
function PeriodOfDay({ peak: current }: { peak: boolean }) {
    return (
        <nav
            aria-label={t('travel.period_of_day')}
            className="inline-flex gap-1 rounded-lg bg-muted p-1 text-sm"
        >
            {[false, true].map((peak) => {
                const url = index.url(peak ? { query: { peak: 1 } } : {});

                return (
                    <a
                        key={url}
                        href={url}
                        aria-current={peak === current || undefined}
                        onClick={(event: MouseEvent) => {
                            event.preventDefault();
                            router.replace<Props>({
                                url,
                                props: (props) => ({ ...props, peak }),
                                preserveState: true,
                                preserveScroll: true,
                            });
                        }}
                        className="rounded-md px-3.5 py-1.5 text-muted-foreground hover:bg-accent hover:text-accent-foreground aria-[current]:bg-background aria-[current]:text-foreground aria-[current]:ring-1 aria-[current]:ring-input pointer-coarse:py-2.5"
                    >
                        {t(peak ? 'travel.in_peak' : 'travel.outside_peak')}
                    </a>
                );
            })}
        </nav>
    );
}

TravelTimes.layout = () => ({
    breadcrumbs: [{ title: t('travel.title'), href: index() }],
});
