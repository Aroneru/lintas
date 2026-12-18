import { Head, Link, usePage } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { DataTable } from '@/components/data-table';
import { Field } from '@/components/field';
import { PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { RoomCode, SyntheticNote } from '@/components/rooms/room-code';
import { SearchForm } from '@/components/search-form';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { shortName } from '@/lib/campus';
import { number } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import type { Options, RoomRow } from '@/rooms/types';
import { create, index, show } from '@/routes/rooms';
import type { Paginated } from '@/types';

type Props = {
    rooms: Paginated<RoomRow>;
    /** Empty texts for filters that aren't used. */
    filters: Record<
        'search' | 'campus' | 'type' | 'step_free' | 'status',
        string
    > & { capacity: number | '' };
    /** Set by links from the map. */
    building: { id: number; name: string } | null;
    campuses: { code: string; name: string }[];
    options: Options;
};

export default function Rooms({
    rooms,
    filters,
    building,
    campuses,
    options,
}: Props) {
    const { can } = usePage().props.auth;
    const { search, campus, ...others } = filters;
    const more = Object.values(others).some((value) => value !== '');
    const filtered =
        more || search !== '' || campus !== '' || building !== null;

    return (
        <div className="mx-auto w-full max-w-6xl space-y-6 p-4 sm:p-6">
            <Head title={t('rooms.title')} />

            <PageHeader title={t('rooms.title')}>
                {can.manageRooms && (
                    <Button asChild>
                        <Link href={create()}>
                            <Plus aria-hidden />
                            {t('rooms.add')}
                        </Link>
                    </Button>
                )}
            </PageHeader>

            <SearchForm action={index.url()} className="space-y-3">
                {building && (
                    <input type="hidden" name="building" value={building.id} />
                )}
                <div className="flex flex-wrap items-end gap-3">
                    <Field label={t('rooms.search')} className="w-full sm:w-80">
                        {(control) => (
                            <Input
                                {...control}
                                type="search"
                                name="search"
                                defaultValue={search}
                                autoComplete="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                enterKeyHint="search"
                            />
                        )}
                    </Field>
                    <Field
                        label={t('rooms.campus')}
                        className="min-w-40 flex-1 sm:flex-none"
                    >
                        {(control) => (
                            <Select
                                {...control}
                                name="campus"
                                defaultValue={campus}
                            >
                                <option value="">{t('rooms.any')}</option>
                                {campuses.map(({ code, name }) => (
                                    <option key={code} value={code}>
                                        {shortName(name)}
                                    </option>
                                ))}
                            </Select>
                        )}
                    </Field>
                    <Button type="submit" variant="secondary">
                        <Search aria-hidden />
                        {t('common.search')}
                    </Button>
                </div>

                <details open={more}>
                    <summary className="w-fit cursor-pointer rounded-md py-1 text-sm font-medium underline-offset-4 hover:underline pointer-coarse:py-3">
                        {t('rooms.filters')}
                    </summary>
                    <div className="grid gap-3 pt-2 sm:grid-cols-2 lg:grid-cols-4">
                        <Field label={t('rooms.type')}>
                            {(control) => (
                                <Select
                                    {...control}
                                    name="type"
                                    defaultValue={filters.type}
                                >
                                    <option value="">{t('rooms.any')}</option>
                                    {options.types.map((type) => (
                                        <option key={type} value={type}>
                                            {t(`rooms.type_${type}`)}
                                        </option>
                                    ))}
                                </Select>
                            )}
                        </Field>
                        <Field label={t('rooms.min_capacity')}>
                            {(control) => (
                                <Input
                                    {...control}
                                    name="capacity"
                                    defaultValue={filters.capacity}
                                    inputMode="numeric"
                                    autoComplete="off"
                                />
                            )}
                        </Field>
                        <Field label={t('rooms.step_free')}>
                            {(control) => (
                                <Select
                                    {...control}
                                    name="step_free"
                                    defaultValue={filters.step_free}
                                >
                                    <option value="">{t('rooms.any')}</option>
                                    {options.step_free.map((value) => (
                                        <option key={value} value={value}>
                                            {t(`rooms.step_free_${value}`)}
                                        </option>
                                    ))}
                                </Select>
                            )}
                        </Field>
                        <Field label={t('rooms.status')}>
                            {(control) => (
                                <Select
                                    {...control}
                                    name="status"
                                    defaultValue={filters.status}
                                >
                                    <option value="">{t('rooms.any')}</option>
                                    {options.statuses.map((status) => (
                                        <option key={status} value={status}>
                                            {t(`rooms.status_${status}`)}
                                        </option>
                                    ))}
                                </Select>
                            )}
                        </Field>
                    </div>
                </details>
            </SearchForm>

            <div className="space-y-3">
                <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                    <p role="status" className="text-muted-foreground">
                        {rooms.total > 0
                            ? tn('rooms.count', rooms.total)
                            : filtered
                              ? t('rooms.none_found')
                              : t('rooms.none_yet')}
                    </p>
                    {building && (
                        <p>
                            {t('rooms.in_building', {
                                building: building.name,
                            })}
                        </p>
                    )}
                    {filtered && (
                        <Link
                            href={index()}
                            className="underline underline-offset-4"
                        >
                            {t('rooms.clear')}
                        </Link>
                    )}
                </div>

                {rooms.data.some((room) => room.synthetic) && <SyntheticNote />}

                {rooms.data.length > 0 && (
                    <DataTable
                        caption={t('rooms.title')}
                        rows={rooms.data}
                        rowKey={(room) => room.id}
                        columns={[
                            {
                                header: t('rooms.code'),
                                cell: (room) => (
                                    <Link
                                        href={show(room.id)}
                                        className="inline-block underline-offset-4 hover:underline pointer-coarse:py-1"
                                    >
                                        <RoomCode {...room} />
                                    </Link>
                                ),
                            },
                            {
                                header: t('rooms.building'),
                                cell: (room) => (
                                    <span className="min-w-0">
                                        {room.building}
                                        <span className="block text-muted-foreground">
                                            {t('rooms.place', {
                                                campus: shortName(room.campus),
                                                floor: room.floor,
                                            })}
                                        </span>
                                    </span>
                                ),
                            },
                            {
                                header: t('rooms.type'),
                                cell: (room) => t(`rooms.type_${room.type}`),
                            },
                            {
                                header: t('rooms.capacity'),
                                align: 'right',
                                cell: (room) => number(room.capacity),
                            },
                            {
                                header: t('rooms.step_free'),
                                cell: (room) =>
                                    t(`rooms.step_free_${room.step_free}`),
                            },
                            {
                                header: t('rooms.status'),
                                cell: (room) =>
                                    t(`rooms.status_${room.status}`),
                            },
                        ]}
                    />
                )}

                <Pagination page={rooms} />
            </div>
        </div>
    );
}

Rooms.layout = () => ({
    breadcrumbs: [{ title: t('rooms.title'), href: index() }],
});
