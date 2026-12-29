import { Head } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import TravelSettingsController from '@/actions/App/Http/Controllers/Travel/TravelSettingsController';
import { DayCheckboxes } from '@/components/days';
import { NumberField } from '@/components/field';
import { FormSection } from '@/components/form-section';
import { PageForm } from '@/components/page-form';
import { PageHeader } from '@/components/page-header';
import { Rows } from '@/components/rows';
import { TimeRange } from '@/components/time-range';
import { errorIn } from '@/lib/forms';
import { t } from '@/lib/i18n';
import { index } from '@/routes/travel';
import { edit } from '@/routes/travel/settings';
import type { PeakHours, Settings } from '@/travel/types';

export default function TravelSettings({ settings }: { settings: Settings }) {
    return (
        <div className="mx-auto w-full max-w-2xl space-y-6 p-4 sm:p-6">
            <Head title={t('travel.settings')} />
            <PageHeader
                title={t('travel.settings')}
                description={t('travel.settings_intro')}
            />

            <PageForm
                form={TravelSettingsController.update.form()}
                version={settings.version}
                cancel={index()}
            >
                {(errors) => {
                    /** What the fields for a number have in common. */
                    const field = (
                        name: Exclude<keyof Settings, keyof PeakHours>,
                    ) => ({
                        name,
                        defaultValue: settings[name],
                        error: errors[name],
                    });

                    return (
                        <>
                            <FormSection title={t('travel.trips')}>
                                <Minutes
                                    {...field('walk_kmh')}
                                    label={t('travel.walk_kmh')}
                                    hint={t('travel.walk_kmh_hint')}
                                    min={1}
                                    max={7}
                                    step={0.1}
                                />
                                <Minutes
                                    {...field('pickup_minutes')}
                                    label={t('travel.pickup_minutes')}
                                    hint={t('travel.pickup_minutes_hint')}
                                />
                                <Minutes
                                    {...field('same_zone_minutes')}
                                    label={t('travel.step_within')}
                                />
                            </FormSection>

                            <FormSection
                                title={t('travel.step_buffer')}
                                note={t('travel.buffers_note')}
                            >
                                <Minutes
                                    {...field('buffer_within')}
                                    label={t('travel.buffer_within')}
                                />
                                <Minutes
                                    {...field('buffer_between')}
                                    label={t('travel.buffer_between')}
                                />
                            </FormSection>

                            <FormSection
                                title={t('travel.peak')}
                                note={t('travel.peak_note')}
                            >
                                <DayCheckboxes
                                    label={t('travel.peak_days')}
                                    name="peak_days"
                                    selected={settings.peak_days}
                                    error={errorIn(errors, 'peak_days')}
                                />
                                <Rows
                                    name="peak_periods"
                                    rows={settings.peak_periods}
                                    title={(number) =>
                                        t('travel.peak_number', { number })
                                    }
                                    add={t('travel.peak_add')}
                                    className="min-w-0"
                                >
                                    {(period, field) => (
                                        <TimeRange
                                            time={period}
                                            field={field}
                                            autoFocus={!period}
                                        />
                                    )}
                                </Rows>
                                <Minutes
                                    {...field('peak_minutes_per_km')}
                                    label={t('travel.peak_minutes_per_km')}
                                    hint={t('travel.peak_minutes_per_km_hint')}
                                    max={20}
                                    step={0.1}
                                />
                            </FormSection>
                        </>
                    );
                }}
            </PageForm>
        </div>
    );
}

/** Up to an hour in whole minutes, unless it says something else. */
function Minutes(props: ComponentProps<typeof NumberField>) {
    return (
        <NumberField
            hint={t('travel.minutes_hint')}
            min={0}
            max={60}
            {...props}
        />
    );
}

TravelSettings.layout = () => ({
    breadcrumbs: [
        { title: t('travel.title'), href: index() },
        { title: t('travel.settings'), href: edit() },
    ],
});
