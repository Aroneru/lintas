import { Form } from '@inertiajs/react';
import { Pencil, PencilLine } from 'lucide-react';
import { useState } from 'react';
import TravelOverrideController from '@/actions/App/Http/Controllers/Travel/TravelOverrideController';
import { ConflictNotice } from '@/components/conflict-notice';
import { DataTable } from '@/components/data-table';
import type { Column } from '@/components/data-table';
import { Field, FocusFirstError } from '@/components/field';
import {
    DeleteButton,
    DeleteQuestion,
    EnteredBy,
    loadLatest,
    RowButtons,
    stay,
} from '@/components/travel/entry';
import type { Way } from '@/components/travel/entry';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { t, tn } from '@/lib/i18n';
import { MODES } from '@/travel/types';
import type { Mode, Override } from '@/travel/types';

type OpenDialog =
    | { type: 'add' }
    | { type: 'change' | 'delete'; override: Override }
    | null;

type Props = {
    way: Way;
    /** At most one for each way to travel. */
    overrides: Override[];
    /** The form for a new time starts with this one. */
    usual: Mode;
    /** Whether there are peak hours at all. */
    hasPeak: boolean;
};

/** The times that count before all others, with the forms to change them. */
export function ManualTimes({ way, overrides, usual, hasPeak }: Props) {
    const [dialog, setDialog] = useState<OpenDialog>(null);
    const close = () => setDialog(null);
    const free = MODES.filter(
        (mode) => !overrides.some((override) => override.mode === mode),
    );

    return (
        <section aria-labelledby="manual" className="space-y-3">
            <h2 id="manual" className="text-lg font-semibold">
                {t('travel.manual')}
            </h2>
            <p className="max-w-prose text-sm text-muted-foreground">
                {t('travel.manual_note')}
            </p>
            {overrides.length > 0 && (
                <DataTable
                    caption={t('travel.manual')}
                    rows={overrides}
                    rowKey={({ id }) => id}
                    columns={[
                        {
                            header: t('travel.mode'),
                            cell: ({ mode }) => t(`travel.mode_${mode}`),
                        },
                        ...minutes(hasPeak),
                        {
                            header: t('travel.reason'),
                            cell: ({ reason }) => (
                                <span className="min-w-0 break-words">
                                    {reason}
                                </span>
                            ),
                        },
                        {
                            header: t('travel.entered_by'),
                            cell: ({ by, updated_at }) => (
                                <EnteredBy name={by} at={updated_at} />
                            ),
                        },
                        {
                            header: t('common.actions'),
                            hideHeader: true,
                            align: 'right',
                            cell: (override) => (
                                <RowButtons>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() =>
                                            setDialog({
                                                type: 'change',
                                                override,
                                            })
                                        }
                                    >
                                        <Pencil aria-hidden />
                                        {t('common.edit')}
                                        <span className="sr-only">
                                            {t(`travel.mode_${override.mode}`)}
                                        </span>
                                    </Button>
                                    <DeleteButton
                                        what={t(`travel.mode_${override.mode}`)}
                                        onClick={() =>
                                            setDialog({
                                                type: 'delete',
                                                override,
                                            })
                                        }
                                    />
                                </RowButtons>
                            ),
                        },
                    ]}
                />
            )}
            {free.length > 0 && (
                <Button
                    variant="outline"
                    onClick={() => setDialog({ type: 'add' })}
                >
                    <PencilLine aria-hidden />
                    {t('travel.manual_add')}
                </Button>
            )}

            <Dialog
                open={dialog !== null}
                onOpenChange={(open) => !open && close()}
            >
                <DialogContent>
                    {dialog?.type === 'add' && (
                        <TimeForm
                            way={way}
                            modes={free}
                            usual={usual}
                            hasPeak={hasPeak}
                            onClose={close}
                        />
                    )}
                    {dialog?.type === 'change' && (
                        <TimeForm
                            way={way}
                            override={dialog.override}
                            modes={[dialog.override.mode]}
                            usual={dialog.override.mode}
                            hasPeak={hasPeak}
                            onClose={close}
                        />
                    )}
                    {dialog?.type === 'delete' && (
                        <DeleteQuestion
                            question={t('travel.manual_delete_question', {
                                mode: t(`travel.mode_${dialog.override.mode}`),
                            })}
                            answer={t('travel.manual_delete')}
                            form={TravelOverrideController.destroy.form(
                                dialog.override.id,
                            )}
                            onClose={close}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </section>
    );
}

/** One column, or two when it matters what time it is. */
function minutes(hasPeak: boolean): Column<Override>[] {
    const normal = (header: string): Column<Override> => ({
        header,
        cell: (override) => tn('travel.count_minutes', override.minutes),
    });

    if (!hasPeak) {
        return [normal(t('travel.minutes'))];
    }

    return [
        normal(t('travel.outside_peak')),
        {
            header: t('travel.in_peak'),
            cell: (override) =>
                override.peak_minutes !== null
                    ? tn('travel.count_minutes', override.peak_minutes)
                    : override.mode !== 'walk' && (
                          <span className="text-muted-foreground">
                              {t('travel.peak_estimated')}
                          </span>
                      ),
        },
    ];
}

/** Goes inside a dialog. */
function TimeForm({
    way,
    override,
    modes,
    usual,
    hasPeak,
    onClose,
}: {
    way: Way;
    /** The time to change, or nothing for a new one. */
    override?: Override;
    /** Those to choose from. */
    modes: Mode[];
    usual: Mode;
    hasPeak: boolean;
    onClose: () => void;
}) {
    const [mode, setMode] = useState(modes.includes(usual) ? usual : modes[0]);

    return (
        <>
            <DialogTitle>
                {override
                    ? t('travel.manual_change', {
                          mode: t(`travel.mode_${mode}`),
                      })
                    : t('travel.manual_add')}
            </DialogTitle>
            <DialogDescription>{t('travel.door_to_door')}</DialogDescription>
            <Form
                {...TravelOverrideController.update.form([...way, mode])}
                options={stay}
                onSuccess={onClose}
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <FocusFirstError errors={errors} />
                        {errors.version && (
                            <ConflictNotice
                                message={errors.version}
                                onReload={() => loadLatest(onClose)}
                            />
                        )}
                        {override ? (
                            <input
                                type="hidden"
                                name="version"
                                value={override.updated_at}
                            />
                        ) : (
                            <Field label={t('travel.mode')}>
                                {(control) => (
                                    <Select
                                        {...control}
                                        value={mode}
                                        onChange={(event) =>
                                            setMode(event.target.value as Mode)
                                        }
                                    >
                                        {modes.map((one) => (
                                            <option key={one} value={one}>
                                                {t(`travel.mode_${one}`)}
                                            </option>
                                        ))}
                                    </Select>
                                )}
                            </Field>
                        )}
                        <Field
                            label={t('travel.minutes')}
                            hint={t('travel.minutes_hint')}
                            error={errors.minutes}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    type="number"
                                    name="minutes"
                                    defaultValue={override?.minutes}
                                    required
                                    min={1}
                                    max={300}
                                    autoComplete="off"
                                />
                            )}
                        </Field>
                        {hasPeak && mode !== 'walk' && (
                            <Field
                                label={t('travel.peak_minutes')}
                                hint={t('travel.peak_minutes_hint')}
                                error={errors.peak_minutes}
                                optional
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        type="number"
                                        name="peak_minutes"
                                        defaultValue={
                                            override?.peak_minutes ?? undefined
                                        }
                                        min={1}
                                        max={300}
                                        autoComplete="off"
                                    />
                                )}
                            </Field>
                        )}
                        <Field
                            label={t('travel.reason')}
                            hint={t('travel.private_hint')}
                            error={errors.reason}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    name="reason"
                                    defaultValue={override?.reason}
                                    required
                                    maxLength={200}
                                    autoComplete="off"
                                />
                            )}
                        </Field>
                        <DialogFooter>
                            <DialogClose>
                                <Button type="button" variant="secondary">
                                    {t('common.cancel')}
                                </Button>
                            </DialogClose>
                            <Button type="submit" disabled={processing}>
                                {t('common.save')}
                            </Button>
                        </DialogFooter>
                    </>
                )}
            </Form>
        </>
    );
}
