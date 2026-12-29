import { Head } from '@inertiajs/react';
import RulesController from '@/actions/App/Http/Controllers/Schedules/RulesController';
import { DayCheckboxes } from '@/components/days';
import { Field, NumberField } from '@/components/field';
import { FormSection } from '@/components/form-section';
import { PageForm } from '@/components/page-form';
import { PageHeader } from '@/components/page-header';
import { Rows } from '@/components/rows';
import { RulesTabs } from '@/components/rules-tabs';
import { TimeRange } from '@/components/time-range';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { errorIn } from '@/lib/forms';
import { t } from '@/lib/i18n';
import { edit } from '@/routes/rules';
import { CLASS_KINDS } from '@/schedules/types';
import type { Break, ClassKind } from '@/schedules/types';

/** See App\Scheduling\Models\ScheduleRules. */
type Rules = {
    days: number[];
    /** Such as "07:00". */
    opens: string;
    closes: string;
    breaks: Break[];
    longest_walk: number;
    version: string;
} & Record<`${ClassKind}_minutes`, number>;

export default function EditRules({ rules }: { rules: Rules }) {
    return (
        <div className="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-6">
            <Head title={t('rules.of_schedules')} />
            <PageHeader
                title={t('rules.of_schedules')}
                description={t('rules.intro')}
            />
            <RulesTabs />

            <PageForm
                form={RulesController.update.form()}
                version={rules.version}
                cancel={edit()}
                className="grid max-w-2xl gap-8"
            >
                {(errors) => (
                    <>
                        <FormSection title={t('rules.hours')}>
                            <DayCheckboxes
                                label={t('rules.days')}
                                name="days"
                                selected={rules.days}
                                error={errorIn(errors, 'days')}
                            />
                            <div className="flex flex-wrap gap-x-4 gap-y-5">
                                {(['opens', 'closes'] as const).map((name) => (
                                    <Field
                                        key={name}
                                        label={t(`rules.${name}`)}
                                        error={errors[name]}
                                        className="min-w-44"
                                    >
                                        {(control) => (
                                            <Input
                                                {...control}
                                                type="time"
                                                name={name}
                                                defaultValue={rules[name]}
                                                required
                                                className="w-32"
                                            />
                                        )}
                                    </Field>
                                ))}
                            </div>
                        </FormSection>

                        <FormSection
                            title={t('rules.per_unit')}
                            note={t('rules.per_unit_note')}
                        >
                            <div className="flex flex-wrap gap-x-4 gap-y-5">
                                {CLASS_KINDS.map((kind) => (
                                    <NumberField
                                        key={kind}
                                        label={t(`schedules.kind_${kind}`)}
                                        hint={t('travel.minutes_hint')}
                                        name={`${kind}_minutes`}
                                        defaultValue={rules[`${kind}_minutes`]}
                                        error={errors[`${kind}_minutes`]}
                                        min={10}
                                        max={240}
                                    />
                                ))}
                            </div>
                        </FormSection>

                        <FormSection
                            title={t('rules.breaks')}
                            note={t('rules.breaks_note')}
                        >
                            <Breaks breaks={rules.breaks} />
                        </FormSection>

                        <FormSection title={t('rules.walking')}>
                            <NumberField
                                label={t('rules.longest_walk')}
                                hint={t('rules.longest_walk_hint')}
                                name="longest_walk"
                                defaultValue={rules.longest_walk}
                                error={errors.longest_walk}
                                min={1}
                                max={120}
                            />
                        </FormSection>
                    </>
                )}
            </PageForm>
        </div>
    );
}

function Breaks({ breaks }: { breaks: Break[] }) {
    return (
        <Rows
            name="breaks"
            rows={breaks}
            title={(number) => t('rules.break_number', { number })}
            add={t('rules.break_add')}
            className="grid min-w-0 flex-1 gap-3 border-l-3 pb-1 pl-4"
        >
            {(row, field) => (
                <>
                    <div className="flex flex-wrap gap-3">
                        <Field
                            label={t('rules.break_name')}
                            error={field('name').error}
                            className="w-full sm:w-56"
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    name={field('name').name}
                                    defaultValue={row?.name}
                                    required
                                    maxLength={60}
                                    autoComplete="off"
                                    autoFocus={!row}
                                />
                            )}
                        </Field>
                        <TimeRange time={row} field={field} />
                    </div>
                    <DayCheckboxes
                        label={t('rules.break_days')}
                        name={field('days').name}
                        selected={row?.days ?? []}
                        error={field('days').error}
                    />
                    <label className="flex w-fit cursor-pointer items-center gap-3 py-1.5 text-sm font-medium pointer-coarse:py-2.5">
                        <Checkbox
                            name={field('active').name}
                            value="1"
                            defaultChecked={row?.active ?? true}
                        />
                        {t('rules.break_on')}
                    </label>
                </>
            )}
        </Rows>
    );
}

EditRules.layout = () => ({
    breadcrumbs: [{ title: t('rules.title'), href: edit() }],
});
