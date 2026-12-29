import { Head } from '@inertiajs/react';
import { useState } from 'react';
import ClassController from '@/actions/App/Http/Controllers/Schedules/ClassController';
import { DayOptions } from '@/components/days';
import { DeleteDialog } from '@/components/delete-dialog';
import {
    CheckboxGroup,
    Field,
    NumberField,
    RadioGroup,
} from '@/components/field';
import { FormSection } from '@/components/form-section';
import { PageForm } from '@/components/page-form';
import { PageHeader } from '@/components/page-header';
import { Rows } from '@/components/rows';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { clock } from '@/lib/format';
import { errorIn } from '@/lib/forms';
import { t, tn } from '@/lib/i18n';
import type { RoomType } from '@/rooms/types';
import { index as schedules, show } from '@/routes/schedules';
import { create, edit, index } from '@/routes/schedules/classes';
import {
    courseWith,
    endOf,
    minutesOf,
    roomCode,
    roomFacts,
    usualMinutes,
} from '@/schedules/class-form';
import type { RoomChoice } from '@/schedules/class-form';
import { CLASS_KINDS } from '@/schedules/types';
import type { ClassKind, ClassValues, Delivery } from '@/schedules/types';

type Options = {
    courses: { code: string; name: string }[];
    groups: string[];
    lecturers: string[];
    /** Only those that are in use. */
    rooms: RoomChoice[];
    zones: { id: number; name: string }[];
    room_types: RoomType[];
    facilities: string[];
    /** For one SKS of each kind. */
    minutes: Record<ClassKind, number>;
};

type Props = {
    schedule: { id: number; name: string };
    /** Null for a new class. */
    class: ClassValues | null;
    options: Options;
};

const nameOf = ({ code, course }: ClassValues) => `${code} ${course}`;

export default function ClassForm({ schedule, class: values, options }: Props) {
    const title = values
        ? t('classes.edit', { name: nameOf(values) })
        : t('classes.new');

    return (
        <div className="mx-auto w-full max-w-2xl space-y-6 p-4 sm:p-6">
            <Head title={title} />
            <PageHeader title={title}>
                {values && (
                    <DeleteDialog
                        question={t('classes.delete_title', {
                            name: nameOf(values),
                        })}
                        note={t('classes.delete_note')}
                        answer={t('classes.delete')}
                        form={ClassController.destroy.form([
                            schedule.id,
                            values.id,
                        ])}
                    />
                )}
            </PageHeader>

            <PageForm
                form={
                    values
                        ? ClassController.update.form([schedule.id, values.id])
                        : ClassController.store.form(schedule.id)
                }
                transform={(data) => ({
                    ...data,
                    room: roomCode(data.room, options.rooms),
                })}
                version={values?.version}
                cancel={index(schedule.id)}
            >
                {(errors) => (
                    <Fields values={values} options={options} errors={errors} />
                )}
            </PageForm>
        </div>
    );
}

function Fields({
    values,
    options,
    errors,
}: {
    values: ClassValues | null;
    options: Options;
    errors: Partial<Record<string, string>>;
}) {
    // Only what other parts of the form depend on. The browser keeps the rest.
    const [code, setCode] = useState(values?.code ?? '');
    const [newCourse, setNewCourse] = useState('');
    const [kind, setKind] = useState(values?.kind ?? 'lecture');
    const [units, setUnits] = useState(String(values?.units ?? ''));
    const [minutes, setMinutes] = useState(String(values?.minutes ?? ''));
    const [start, setStart] = useState(values?.start ?? '');
    const [delivery, setDelivery] = useState<Delivery>(
        values?.delivery ?? 'on_site',
    );

    const known = courseWith(code, options.courses);
    const usual = usualMinutes(kind, units, options.minutes);
    const length = minutesOf(minutes, usual);
    const end = endOf(start, length);
    const room = options.rooms.find(({ code }) => code === values?.room);

    return (
        <>
            <FormSection title={t('schedules.course')}>
                <Field
                    label={t('courses.code')}
                    hint={t('classes.code_hint')}
                    error={errors.code}
                    className="max-w-xs"
                >
                    {(control) => (
                        <Input
                            {...control}
                            name="code"
                            list="courses"
                            value={code}
                            onChange={(event) => setCode(event.target.value)}
                            required
                            maxLength={20}
                            autoComplete="off"
                            spellCheck={false}
                        />
                    )}
                </Field>
                <Field
                    label={t('courses.name')}
                    hint={t('classes.course_hint')}
                    error={errors.course}
                >
                    {(control) => (
                        <Input
                            {...control}
                            name="course"
                            value={known?.name ?? newCourse}
                            onChange={(event) =>
                                setNewCourse(event.target.value)
                            }
                            // It has one name, in all schedules.
                            readOnly={known !== undefined}
                            required
                            maxLength={150}
                            autoComplete="off"
                            className="read-only:bg-muted read-only:text-muted-foreground"
                        />
                    )}
                </Field>
                <RadioGroup
                    label={t('classes.kind')}
                    name="kind"
                    options={CLASS_KINDS.map((kind) => ({
                        value: kind,
                        label: t(`schedules.kind_${kind}`),
                    }))}
                    selected={kind}
                    onChoose={setKind}
                />
                <NumberField
                    label={t('classes.units')}
                    name="units"
                    defaultValue={units}
                    onChange={(event) => setUnits(event.target.value)}
                    error={errors.units}
                    // The server asks for it if the length is empty too.
                    optional={minutes !== ''}
                    min={1}
                    max={12}
                />
            </FormSection>

            <FormSection
                title={t('classes.students')}
                note={t('classes.students_note')}
            >
                <Rows
                    name="groups"
                    rows={values?.groups.length ? values.groups : ['']}
                    title={(number) => t('classes.group_number', { number })}
                    add={t('classes.group_add')}
                >
                    {(group, field, title) => (
                        <Field label={title} error={field().error}>
                            {(control) => (
                                <Input
                                    {...control}
                                    name={field().name}
                                    list="groups"
                                    defaultValue={group}
                                    autoComplete="off"
                                    spellCheck={false}
                                    autoFocus={group === undefined}
                                />
                            )}
                        </Field>
                    )}
                </Rows>
                <NumberField
                    label={t('classes.size')}
                    hint={t('classes.size_hint')}
                    name="size"
                    defaultValue={values?.size ?? ''}
                    error={errors.size}
                    optional
                    min={1}
                    max={5000}
                />
            </FormSection>

            <FormSection
                title={t('schedules.lecturer')}
                note={t('classes.lecturers_note')}
            >
                <Rows
                    name="lecturers"
                    rows={
                        values?.lecturers.length
                            ? values.lecturers
                            : [{ name: '', weeks: '' }]
                    }
                    title={(number) => t('classes.lecturer_number', { number })}
                    add={t('classes.lecturer_add')}
                    className="grid min-w-0 flex-1 gap-3 sm:grid-cols-[minmax(0,1fr)_11rem]"
                >
                    {(lecturer, field) => (
                        <>
                            <Field
                                label={t('classes.lecturer')}
                                error={field('name').error}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        name={field('name').name}
                                        list="lecturers"
                                        defaultValue={lecturer?.name}
                                        autoComplete="off"
                                        spellCheck={false}
                                        autoFocus={lecturer === undefined}
                                    />
                                )}
                            </Field>
                            <Field
                                label={t('classes.weeks')}
                                error={field('weeks').error}
                                optional
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        name={field('weeks').name}
                                        defaultValue={lecturer?.weeks}
                                        autoComplete="off"
                                    />
                                )}
                            </Field>
                        </>
                    )}
                </Rows>
            </FormSection>

            <FormSection title={t('schedules.time')}>
                <div className="space-y-2">
                    <div className="flex flex-wrap gap-x-4 gap-y-5">
                        <Field
                            label={t('classes.day')}
                            error={errors.day}
                            className="w-48"
                        >
                            {(control) => (
                                <Select
                                    {...control}
                                    name="day"
                                    defaultValue={values?.day ?? ''}
                                >
                                    <option value="">
                                        {t('schedules.no_time')}
                                    </option>
                                    <DayOptions />
                                </Select>
                            )}
                        </Field>
                        <Field
                            label={t('classes.start')}
                            error={errors.start}
                            className="min-w-32"
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    type="time"
                                    name="start"
                                    defaultValue={start}
                                    onChange={(event) =>
                                        setStart(event.target.value)
                                    }
                                    className="w-32"
                                />
                            )}
                        </Field>
                    </div>
                    {/* It keeps its height, so nothing below moves. */}
                    <output className="block min-h-5 text-sm font-medium tabular-nums">
                        {end !== null &&
                            length !== null &&
                            t('classes.ends', {
                                time: clock(end),
                                minutes: tn('travel.count_minutes', length),
                            })}
                    </output>
                </div>
                <NumberField
                    label={t('classes.minutes')}
                    hint={
                        usual === null
                            ? t('classes.minutes_hint')
                            : t('classes.minutes_usual', {
                                  minutes: tn('travel.count_minutes', usual),
                                  units: Number(units),
                              })
                    }
                    name="minutes"
                    defaultValue={minutes}
                    onChange={(event) => setMinutes(event.target.value)}
                    error={errors.minutes}
                    optional
                    min={1}
                    max={1440}
                />
                <Field
                    label={t('classes.weeks')}
                    hint={t('classes.weeks_hint')}
                    error={errors.weeks}
                    optional
                    className="max-w-xs"
                >
                    {(control) => (
                        <Input
                            {...control}
                            name="weeks"
                            defaultValue={values?.weeks}
                            autoComplete="off"
                        />
                    )}
                </Field>
            </FormSection>

            <FormSection title={t('schedules.place')}>
                <RadioGroup
                    label={t('classes.where')}
                    name="delivery"
                    options={[
                        { value: 'on_site', label: t('classes.on_site') },
                        { value: 'online', label: t('schedules.online') },
                        { value: 'field', label: t('schedules.field') },
                    ]}
                    selected={delivery}
                    onChoose={setDelivery}
                />
                {/* Hidden, but not gone: nobody loses what they filled in. */}
                <div hidden={delivery !== 'on_site'} className="space-y-5">
                    <Field
                        label={t('classes.room')}
                        hint={t('classes.room_hint')}
                        error={errors.room}
                        optional
                    >
                        {(control) => (
                            <Input
                                {...control}
                                name="room"
                                list="rooms"
                                defaultValue={
                                    room
                                        ? roomFacts(room)
                                        : (values?.room ?? '')
                                }
                                autoComplete="off"
                                spellCheck={false}
                            />
                        )}
                    </Field>
                    <Needs values={values} options={options} errors={errors} />
                </div>
                <div hidden={delivery !== 'field'}>
                    <Field
                        label={t('zones.one')}
                        hint={t('classes.zone_hint')}
                        error={errors.zone_id}
                        className="max-w-xs"
                    >
                        {(control) => (
                            <Select
                                {...control}
                                name="zone_id"
                                defaultValue={values?.zone_id ?? ''}
                                required={delivery === 'field'}
                            >
                                <option value="" disabled>
                                    {t('classes.choose_zone')}
                                </option>
                                {options.zones.map(({ id, name }) => (
                                    <option key={id} value={id}>
                                        {name}
                                    </option>
                                ))}
                            </Select>
                        )}
                    </Field>
                </div>
            </FormSection>

            <Suggestions options={options} />
        </>
    );
}

/** What kind of room a class needs. Most classes fit in any of them. */
function Needs({
    values,
    options,
    errors,
}: {
    values: ClassValues | null;
    options: Options;
    errors: Partial<Record<string, string>>;
}) {
    const types = values?.room_types ?? [];
    const facilities = values?.facilities ?? [];
    const wrong =
        errorIn(errors, 'room_types') ?? errorIn(errors, 'facilities');

    return (
        <details
            open={types.length > 0 || facilities.length > 0 || Boolean(wrong)}
        >
            <summary className="w-fit cursor-pointer text-sm font-medium underline-offset-4 hover:underline pointer-coarse:py-3">
                {t('classes.needs')}
            </summary>
            <div className="space-y-5 pt-3">
                <CheckboxGroup
                    label={t('classes.room_types')}
                    name="room_types"
                    options={options.room_types.map((type) => ({
                        value: type,
                        label: t(`rooms.type_${type}`),
                    }))}
                    selected={types}
                    error={errorIn(errors, 'room_types')}
                    className="grid gap-x-6 sm:grid-cols-2"
                />
                {options.facilities.length > 0 && (
                    <CheckboxGroup
                        label={t('classes.needed_facilities')}
                        name="facilities"
                        options={options.facilities.map((name) => ({
                            value: name,
                            label: name,
                        }))}
                        selected={facilities}
                        error={errorIn(errors, 'facilities')}
                        className="grid gap-x-6 sm:grid-cols-2"
                    />
                )}
            </div>
        </details>
    );
}

/** What the browser offers while someone types. */
function Suggestions({
    options: { courses, groups, lecturers, rooms },
}: {
    options: Options;
}) {
    return (
        <>
            <datalist id="courses">
                {courses.map(({ code, name }) => (
                    <option key={code} value={code} label={name} />
                ))}
            </datalist>
            {Object.entries({
                groups,
                lecturers,
                rooms: rooms.map(roomFacts),
            }).map(([id, texts]) => (
                <datalist key={id} id={id}>
                    {texts.map((text) => (
                        <option key={text} value={text} />
                    ))}
                </datalist>
            ))}
        </>
    );
}

ClassForm.layout = ({ schedule, class: values }: Props) => ({
    breadcrumbs: [
        { title: t('schedules.title'), href: schedules() },
        { title: schedule.name, href: show(schedule.id) },
        { title: t('classes.title'), href: index(schedule.id) },
        values
            ? {
                  title: t('classes.edit_this'),
                  href: edit([schedule.id, values.id]),
              }
            : { title: t('classes.new'), href: create(schedule.id) },
    ],
});
