import { Form, Head, Link, router } from '@inertiajs/react';
import RoomController from '@/actions/App/Http/Controllers/Rooms/RoomController';
import { ConflictNotice } from '@/components/conflict-notice';
import { CheckboxGroup, Field, FocusFirstError } from '@/components/field';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useLeaveWarning } from '@/hooks/use-leave-warning';
import { shortName } from '@/lib/campus';
import { errorIn } from '@/lib/forms';
import { t } from '@/lib/i18n';
import type { Options, RoomValues } from '@/rooms/types';
import { map } from '@/routes';
import { create, edit, index, show } from '@/routes/rooms';

type Props = {
    /** Null for a new room. */
    room: RoomValues | null;
    buildings: {
        campus: string;
        buildings: { id: number; name: string }[];
    }[];
    facilities: string[];
    options: Options;
};

export default function RoomForm({
    room,
    buildings,
    facilities,
    options,
}: Props) {
    const title = room ? t('rooms.edit', { code: room.code }) : t('rooms.new');

    return (
        <div className="mx-auto w-full max-w-2xl space-y-6 p-4 sm:p-6">
            <Head title={title} />
            <PageHeader title={title} />

            <Form
                // Start again after loading the latest data.
                key={room?.version}
                {...(room
                    ? RoomController.update.form(room.id)
                    : RoomController.store.form())}
                options={{ preserveScroll: true }}
                className="grid gap-6"
            >
                {({ errors, processing, isDirty }) => (
                    <>
                        <FocusFirstError errors={errors} />
                        <LeaveWarning when={isDirty && !processing} />
                        {errors.version && (
                            <ConflictNotice
                                message={errors.version}
                                onReload={() => router.reload()}
                            />
                        )}
                        {room && (
                            <input
                                type="hidden"
                                name="version"
                                value={room.version}
                            />
                        )}

                        <Field
                            label={t('rooms.code')}
                            error={errors.code}
                            className="max-w-xs"
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    name="code"
                                    defaultValue={room?.code}
                                    required
                                    maxLength={40}
                                    autoComplete="off"
                                    spellCheck={false}
                                />
                            )}
                        </Field>

                        <Field
                            label={t('rooms.aliases')}
                            hint={t('rooms.aliases_hint')}
                            error={errorIn(errors, 'aliases')}
                            optional
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    name="aliases"
                                    defaultValue={room?.aliases.join(', ')}
                                    autoComplete="off"
                                    spellCheck={false}
                                />
                            )}
                        </Field>

                        <Field
                            label={t('rooms.building')}
                            hint={
                                <>
                                    {t('rooms.building_hint')}{' '}
                                    <Link
                                        href={map()}
                                        className="underline underline-offset-4"
                                    >
                                        {t('rooms.name_building')}
                                    </Link>
                                </>
                            }
                            error={errors.building_id}
                        >
                            {(control) => (
                                <Select
                                    {...control}
                                    name="building_id"
                                    defaultValue={room?.building_id ?? ''}
                                    required
                                >
                                    <option value="" disabled>
                                        {t('rooms.choose_building')}
                                    </option>
                                    {buildings.map((group) => (
                                        <optgroup
                                            key={group.campus}
                                            label={shortName(group.campus)}
                                        >
                                            {group.buildings.map(
                                                ({ id, name }) => (
                                                    <option key={id} value={id}>
                                                        {name}
                                                    </option>
                                                ),
                                            )}
                                        </optgroup>
                                    ))}
                                </Select>
                            )}
                        </Field>

                        <div className="grid gap-6 sm:grid-cols-2">
                            <Field
                                label={t('rooms.floor')}
                                hint={t('rooms.floor_hint')}
                                error={errors.floor}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        type="number"
                                        name="floor"
                                        defaultValue={room?.floor}
                                        required
                                        min={-5}
                                        max={60}
                                        autoComplete="off"
                                    />
                                )}
                            </Field>
                            <Field
                                label={t('rooms.capacity')}
                                hint={t('rooms.capacity_hint')}
                                error={errors.capacity}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        type="number"
                                        name="capacity"
                                        defaultValue={room?.capacity}
                                        required
                                        min={1}
                                        max={5000}
                                        autoComplete="off"
                                    />
                                )}
                            </Field>
                            <Field label={t('rooms.type')} error={errors.type}>
                                {(control) => (
                                    <Select
                                        {...control}
                                        name="type"
                                        defaultValue={room?.type ?? 'classroom'}
                                    >
                                        {options.types.map((type) => (
                                            <option key={type} value={type}>
                                                {t(`rooms.type_${type}`)}
                                            </option>
                                        ))}
                                    </Select>
                                )}
                            </Field>
                            <Field
                                label={t('rooms.status')}
                                error={errors.status}
                            >
                                {(control) => (
                                    <Select
                                        {...control}
                                        name="status"
                                        defaultValue={room?.status ?? 'active'}
                                    >
                                        {options.statuses.map((status) => (
                                            <option key={status} value={status}>
                                                {t(`rooms.status_${status}`)}
                                            </option>
                                        ))}
                                    </Select>
                                )}
                            </Field>
                        </div>

                        <Field
                            label={t('rooms.step_free_question')}
                            hint={t('rooms.step_free_hint')}
                            error={errors.step_free}
                        >
                            {(control) => (
                                <Select
                                    {...control}
                                    name="step_free"
                                    defaultValue={room?.step_free ?? 'unknown'}
                                    className="sm:max-w-xs"
                                >
                                    {options.step_free.map((value) => (
                                        <option key={value} value={value}>
                                            {t(`rooms.step_free_${value}`)}
                                        </option>
                                    ))}
                                </Select>
                            )}
                        </Field>

                        {facilities.length > 0 && (
                            <CheckboxGroup
                                label={t('rooms.facilities')}
                                name="facilities"
                                options={facilities.map((name) => ({
                                    value: name,
                                    label: name,
                                }))}
                                selected={room?.facilities ?? []}
                                className="grid gap-x-6 sm:grid-cols-2"
                            />
                        )}
                        <Field
                            label={t('rooms.other_facilities')}
                            hint={t('rooms.other_facilities_hint')}
                            error={errorIn(errors, 'facilities')}
                            optional
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    name="other_facilities"
                                    autoComplete="off"
                                />
                            )}
                        </Field>

                        <Field
                            label={t('rooms.managed_by')}
                            hint={t('rooms.managed_by_hint')}
                            error={errors.managed_by}
                            optional
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    name="managed_by"
                                    defaultValue={room?.managed_by ?? ''}
                                    maxLength={120}
                                    autoComplete="off"
                                />
                            )}
                        </Field>

                        <Field
                            label={t('rooms.note')}
                            hint={t('rooms.note_hint')}
                            error={errors.note}
                            optional
                        >
                            {(control) => (
                                <Textarea
                                    {...control}
                                    name="note"
                                    defaultValue={room?.note ?? ''}
                                    maxLength={1000}
                                    rows={3}
                                />
                            )}
                        </Field>

                        <div className="flex flex-wrap gap-2 border-t pt-4">
                            <Button type="submit" disabled={processing}>
                                {t('common.save')}
                            </Button>
                            <Button variant="secondary" asChild>
                                <Link href={room ? show(room.id) : index()}>
                                    {t('common.cancel')}
                                </Link>
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </div>
    );
}

function LeaveWarning({ when }: { when: boolean }) {
    useLeaveWarning(when, t('common.discard'));

    return null;
}

RoomForm.layout = ({ room }: Props) => ({
    breadcrumbs: [
        { title: t('rooms.title'), href: index() },
        ...(room
            ? [
                  { title: room.code, href: show(room.id) },
                  { title: t('common.edit'), href: edit(room.id) },
              ]
            : [{ title: t('rooms.new'), href: create() }]),
    ],
});
