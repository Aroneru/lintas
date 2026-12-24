import { Form, Head, Link, router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import TravelSettingsController from '@/actions/App/Http/Controllers/Travel/TravelSettingsController';
import { ConflictNotice } from '@/components/conflict-notice';
import { CheckboxGroup, Field, FocusFirstError } from '@/components/field';
import InputError from '@/components/input-error';
import { LeaveWarning } from '@/components/leave-warning';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { errorIn } from '@/lib/forms';
import { t } from '@/lib/i18n';
import type { MessageKey } from '@/lib/i18n';
import { index } from '@/routes/travel';
import { edit } from '@/routes/travel/settings';
import type { PeakHours, Settings } from '@/travel/types';

type Errors = Partial<Record<string, string>>;

export default function TravelSettings({ settings }: { settings: Settings }) {
    return (
        <div className="mx-auto w-full max-w-2xl space-y-6 p-4 sm:p-6">
            <Head title={t('travel.settings')} />
            <PageHeader
                title={t('travel.settings')}
                description={t('travel.settings_intro')}
            />

            <Form
                // Start again after loading the latest data.
                key={settings.version}
                {...TravelSettingsController.update.form()}
                options={{ preserveScroll: true }}
                className="grid gap-8"
            >
                {({ errors, processing, isDirty, clearErrors }) => {
                    /** What the fields for a number have in common. */
                    const numberField = (
                        name: Exclude<keyof Settings, keyof PeakHours>,
                    ) => ({
                        name,
                        defaultValue: settings[name],
                        error: errors[name],
                    });

                    return (
                        <>
                            <FocusFirstError errors={errors} />
                            <LeaveWarning when={isDirty && !processing} />
                            {errors.version && (
                                <ConflictNotice
                                    message={errors.version}
                                    onReload={() => router.reload()}
                                />
                            )}
                            <input
                                type="hidden"
                                name="version"
                                value={settings.version}
                            />

                            <Section title={t('travel.trips')}>
                                <NumberField
                                    {...numberField('walk_kmh')}
                                    label={t('travel.walk_kmh')}
                                    hint={t('travel.walk_kmh_hint')}
                                    min={1}
                                    max={7}
                                    step={0.1}
                                />
                                <NumberField
                                    {...numberField('pickup_minutes')}
                                    label={t('travel.pickup_minutes')}
                                    hint={t('travel.pickup_minutes_hint')}
                                />
                                <NumberField
                                    {...numberField('same_zone_minutes')}
                                    label={t('travel.step_within')}
                                />
                            </Section>

                            <Section
                                title={t('travel.step_buffer')}
                                note={t('travel.buffers_note')}
                            >
                                <NumberField
                                    {...numberField('buffer_within')}
                                    label={t('travel.buffer_within')}
                                />
                                <NumberField
                                    {...numberField('buffer_between')}
                                    label={t('travel.buffer_between')}
                                />
                            </Section>

                            <Section
                                title={t('travel.peak')}
                                note={t('travel.peak_note')}
                            >
                                <CheckboxGroup
                                    label={t('travel.peak_days')}
                                    name="peak_days"
                                    options={[1, 2, 3, 4, 5, 6, 7].map(
                                        (day) => ({
                                            value: String(day),
                                            label: t(
                                                `day.${day}` as MessageKey,
                                            ),
                                        }),
                                    )}
                                    selected={settings.peak_days.map(String)}
                                    error={errorIn(errors, 'peak_days')}
                                    className="grid grid-cols-3 gap-x-6 sm:flex sm:flex-wrap"
                                />
                                <Periods
                                    periods={settings.peak_periods}
                                    errors={errors}
                                    // The rows after it get another number.
                                    onRemove={() =>
                                        clearErrors(
                                            'peak_periods',
                                            ...Object.keys(errors).filter(
                                                (name) =>
                                                    name.startsWith(
                                                        'peak_periods.',
                                                    ),
                                            ),
                                        )
                                    }
                                />
                                <NumberField
                                    {...numberField('peak_minutes_per_km')}
                                    label={t('travel.peak_minutes_per_km')}
                                    hint={t('travel.peak_minutes_per_km_hint')}
                                    max={20}
                                    step={0.1}
                                />
                            </Section>

                            <div className="flex flex-wrap gap-2 border-t pt-4">
                                <Button type="submit" disabled={processing}>
                                    {t('common.save')}
                                </Button>
                                <Button variant="secondary" asChild>
                                    <Link href={index()}>
                                        {t('common.cancel')}
                                    </Link>
                                </Button>
                            </div>
                        </>
                    );
                }}
            </Form>
        </div>
    );
}

/** Fields that belong together. */
function Section({
    title,
    note,
    children,
}: {
    title: string;
    note?: string;
    children: ReactNode;
}) {
    const id = useId();

    return (
        <fieldset aria-describedby={note && id} className="min-w-0 space-y-5">
            <legend className="mb-4">
                <h2 className="text-lg font-semibold">{title}</h2>
            </legend>
            {note && (
                <p id={id} className="-mt-3 text-sm text-muted-foreground">
                    {note}
                </p>
            )}
            {children}
        </fieldset>
    );
}

/** Up to an hour in whole minutes, unless it says something else. */
function NumberField({
    label,
    hint = t('travel.minutes_hint'),
    error,
    ...input
}: {
    label: string;
    hint?: string;
    error?: string;
} & ComponentProps<typeof Input>) {
    return (
        <Field label={label} hint={hint} error={error}>
            {(control) => (
                <Input
                    {...control}
                    type="number"
                    required
                    min={0}
                    max={60}
                    autoComplete="off"
                    {...input}
                    className="max-w-32"
                />
            )}
        </Field>
    );
}

type Row = { key: number; from?: string; until?: string };

/** The hours of peak traffic: as many as someone needs, or none. */
function Periods({
    periods,
    errors,
    onRemove,
}: {
    periods: PeakHours['peak_periods'];
    errors: Errors;
    onRemove: () => void;
}) {
    const [rows, setRows] = useState<Row[]>(() =>
        periods.map((period, key) => ({ key, ...period })),
    );
    const addButton = useRef<HTMLButtonElement>(null);

    return (
        <fieldset className="grid gap-4">
            <legend className="mb-4 text-sm leading-none font-medium">
                {t('travel.peak')}
            </legend>
            {rows.map((row, place) => {
                const name = t('travel.peak_number', { number: place + 1 });

                return (
                    <div
                        key={row.key}
                        role="group"
                        aria-label={name}
                        className="flex items-start gap-3"
                    >
                        {(['from', 'until'] as const).map((end) => (
                            <Field
                                key={end}
                                label={t(`travel.peak_${end}`)}
                                error={errors[`peak_periods.${place}.${end}`]}
                                className="w-32"
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        type="time"
                                        name={`peak_periods[${place}][${end}]`}
                                        defaultValue={row[end]}
                                        required
                                        // Someone just added this row.
                                        autoFocus={
                                            end === 'from' &&
                                            row.from === undefined
                                        }
                                    />
                                )}
                            </Field>
                        ))}
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label={`${t('common.delete')} ${name}`}
                            onClick={() => {
                                setRows(
                                    rows.filter(({ key }) => key !== row.key),
                                );
                                onRemove();
                                addButton.current?.focus();
                            }}
                            className="mt-5.5"
                        >
                            <Trash2 aria-hidden />
                        </Button>
                    </div>
                );
            })}
            <InputError message={errors.peak_periods} />
            <Button
                ref={addButton}
                type="button"
                variant="outline"
                onClick={() =>
                    setRows([
                        ...rows,
                        { key: Math.max(0, ...rows.map(({ key }) => key)) + 1 },
                    ])
                }
                className="w-fit"
            >
                <Plus aria-hidden />
                {t('travel.peak_add')}
            </Button>
        </fieldset>
    );
}

TravelSettings.layout = () => ({
    breadcrumbs: [
        { title: t('travel.title'), href: index() },
        { title: t('travel.settings'), href: edit() },
    ],
});
