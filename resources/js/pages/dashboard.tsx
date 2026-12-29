import { Head, Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { CampusLine } from '@/components/campus-line';
import { DataTable } from '@/components/data-table';
import { placeUrl } from '@/components/map/place-link';
import { PageHeader } from '@/components/page-header';
import { SyntheticNote } from '@/components/rooms/room-code';
import { ScheduleTable } from '@/components/schedules/schedule-table';
import type { ScheduleRow } from '@/components/schedules/schedule-table';
import { StatusMessage } from '@/components/status-message';
import { shortName } from '@/lib/campus';
import { number } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import type { CampusStop } from '@/map/types';
import { dashboard, map } from '@/routes';
import { index as rooms } from '@/routes/rooms';
import { index as allSchedules } from '@/routes/schedules';
import { show as importSchedule } from '@/routes/schedules/import';
import { index as travel } from '@/routes/travel';

type Place = { id: number; name: string; campus: string };

type Gaps = {
    /** Zones whose outline is only an estimate. */
    zones: Place[];
    /** Buildings with rooms that aren't in any zone. */
    buildings: Place[];
    /** Campuses where no building has a name or a code. */
    campuses: { code: string; name: string }[];
    /** How many rooms may or may not be reachable without stairs. */
    rooms: number;
    /**
     * How many pairs of zones have no travel time, and how many zones changed
     * after it was calculated. Null for people who can't enter times.
     */
    travel: { missing: number; outdated: number } | null;
};

type Counts = {
    code: string;
    name: string;
    zones: number;
    buildings: number;
    /** With a name or a code, so people can recognise them. */
    named_buildings: number;
    rooms: number;
    synthetic_rooms: number;
};

type Props = {
    campuses: CampusStop[];
    /** The newest ones. Null for people who don't manage schedules. */
    schedules: ScheduleRow[] | null;
    counts: Counts[];
    /** Null for people who can't complete any of it. */
    gaps: Gaps | null;
};

export default function Dashboard({
    campuses,
    schedules,
    counts,
    gaps,
}: Props) {
    return (
        <div className="mx-auto w-full max-w-6xl space-y-8 p-4 sm:p-6">
            <Head title={t('nav.dashboard')} />
            <PageHeader title={t('nav.dashboard')} />

            {campuses.length > 0 && (
                <div className="space-y-1">
                    <CampusLine campuses={campuses} />
                    <p className="text-xs text-muted-foreground">
                        {t('map.line_note')}
                    </p>
                </div>
            )}

            {schedules && <LatestSchedules schedules={schedules} />}

            {gaps && <GapList gaps={gaps} />}

            <section className="space-y-3">
                <h2 className="text-lg font-semibold">
                    {t('dashboard.counts')}
                </h2>
                {counts.some((campus) => campus.synthetic_rooms > 0) && (
                    <SyntheticNote />
                )}
                <DataTable
                    caption={t('dashboard.counts')}
                    rows={counts}
                    rowKey={({ code }) => code}
                    columns={[
                        {
                            header: t('rooms.campus'),
                            cell: ({ code, name }) => (
                                <Link
                                    href={map(code)}
                                    className="inline-block font-medium underline-offset-4 hover:underline pointer-coarse:py-1"
                                >
                                    {shortName(name)}
                                </Link>
                            ),
                        },
                        {
                            header: t('dashboard.zones'),
                            align: 'right',
                            cell: ({ zones }) => number(zones),
                        },
                        {
                            header: t('dashboard.buildings'),
                            align: 'right',
                            cell: ({ buildings }) => number(buildings),
                        },
                        {
                            header: t('dashboard.named_buildings'),
                            align: 'right',
                            cell: (campus) => number(campus.named_buildings),
                        },
                        {
                            header: t('rooms.title'),
                            align: 'right',
                            cell: (campus) =>
                                campus.rooms > 0 ? (
                                    <Link
                                        href={rooms({
                                            query: { campus: campus.code },
                                        })}
                                        className="underline underline-offset-4"
                                    >
                                        {number(campus.rooms)}
                                    </Link>
                                ) : (
                                    number(0)
                                ),
                        },
                    ]}
                />
            </section>
        </div>
    );
}

function LatestSchedules({ schedules }: { schedules: ScheduleRow[] }) {
    const isEmpty = schedules.length === 0;

    return (
        <section className="space-y-3">
            <div className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
                <h2 className="text-lg font-semibold">
                    {t('dashboard.schedules')}
                </h2>
                <Link
                    href={isEmpty ? importSchedule() : allSchedules()}
                    className="text-sm underline underline-offset-4 pointer-coarse:py-2"
                >
                    {t(
                        isEmpty
                            ? 'schedules.import_title'
                            : 'dashboard.all_schedules',
                    )}
                </Link>
            </div>
            {isEmpty ? (
                <p className="max-w-prose text-muted-foreground">
                    {t('schedules.none_yet')}
                </p>
            ) : (
                <ScheduleTable
                    caption={t('dashboard.schedules')}
                    schedules={schedules}
                />
            )}
        </section>
    );
}

function GapList({ gaps }: { gaps: Gaps }) {
    const travelTimes = {
        text: t('dashboard.gap_travel_link'),
        href: travel(),
    };
    const { zones, buildings, campuses } = gaps;
    const { missing, outdated } = gaps.travel ?? { missing: 0, outdated: 0 };
    const complete =
        zones.length +
            buildings.length +
            campuses.length +
            gaps.rooms +
            missing +
            outdated ===
        0;

    return (
        <section className="space-y-3">
            <h2 className="text-lg font-semibold">{t('dashboard.gaps')}</h2>
            {complete ? (
                <StatusMessage>{t('dashboard.complete')}</StatusMessage>
            ) : (
                <ul className="divide-y border-y">
                    {zones.length > 0 && (
                        <Gap
                            title={tn('dashboard.gap_zones', zones.length)}
                            why={t('dashboard.gap_zones_why')}
                            links={zones.map(({ id, name, campus }) => ({
                                text: name,
                                href: placeUrl(campus, { type: 'zone', id }),
                            }))}
                        />
                    )}
                    {buildings.length > 0 && (
                        <Gap
                            title={tn(
                                'dashboard.gap_buildings',
                                buildings.length,
                            )}
                            why={t('dashboard.gap_buildings_why')}
                            links={buildings.map(({ id, name, campus }) => ({
                                text: name,
                                href: placeUrl(campus, {
                                    type: 'building',
                                    id,
                                }),
                            }))}
                        />
                    )}
                    {campuses.length > 0 && (
                        <Gap
                            title={tn(
                                'dashboard.gap_campuses',
                                campuses.length,
                            )}
                            why={t('dashboard.gap_campuses_why')}
                            links={campuses.map(({ code, name }) => ({
                                text: shortName(name),
                                href: map.url(code),
                            }))}
                        />
                    )}
                    {gaps.rooms > 0 && (
                        <Gap
                            title={tn('dashboard.gap_rooms', gaps.rooms)}
                            why={t('dashboard.gap_rooms_why')}
                            links={[
                                {
                                    text: t('dashboard.gap_rooms_link'),
                                    href: rooms({
                                        query: { step_free: 'unknown' },
                                    }),
                                },
                            ]}
                        />
                    )}
                    {missing > 0 && (
                        <Gap
                            title={tn('travel.count_missing', missing)}
                            why={t('travel.missing_why')}
                            links={[travelTimes]}
                        />
                    )}
                    {outdated > 0 && (
                        <Gap
                            title={tn('travel.count_outdated', outdated)}
                            why={t('dashboard.gap_travel_why')}
                            links={[travelTimes]}
                        />
                    )}
                </ul>
            )}
        </section>
    );
}

/** Something that is missing, why that matters, and where to complete it. */
function Gap({
    title,
    why,
    links,
}: {
    title: string;
    why: string;
    links: { text: string; href: NonNullable<InertiaLinkProps['href']> }[];
}) {
    return (
        <li className="space-y-1 py-3">
            <h3 className="font-medium">{title}</h3>
            <p className="max-w-prose text-sm text-muted-foreground">{why}</p>
            <ul className="flex flex-wrap gap-x-5 gap-y-1 text-sm">
                {links.map(({ text, href }) => (
                    <li key={text}>
                        <Link
                            href={href}
                            className="inline-block underline underline-offset-4 pointer-coarse:py-2"
                        >
                            {text}
                        </Link>
                    </li>
                ))}
            </ul>
        </li>
    );
}

Dashboard.layout = () => ({
    breadcrumbs: [{ title: t('nav.dashboard'), href: dashboard() }],
});
