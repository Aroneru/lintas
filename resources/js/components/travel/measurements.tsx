import { Form } from '@inertiajs/react';
import { Timer } from 'lucide-react';
import { useState } from 'react';
import TravelRunController from '@/actions/App/Http/Controllers/Travel/TravelRunController';
import { DataTable } from '@/components/data-table';
import { Field, FocusFirstError } from '@/components/field';
import {
    DeleteButton,
    DeleteQuestion,
    EnteredBy,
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
import { moment } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { MODES } from '@/travel/types';
import type { Mode, Run } from '@/travel/types';

type Props = {
    way: Way;
    /** The newest first. */
    runs: Run[];
    /** The form starts with this one. */
    usual: Mode;
};

/** Trips that people timed, with the forms to add and delete them. */
export function Measurements({ way, runs, usual }: Props) {
    const [dialog, setDialog] = useState<'add' | Run | null>(null);
    const close = () => setDialog(null);

    return (
        <section aria-labelledby="measured" className="space-y-3">
            <h2 id="measured" className="text-lg font-semibold">
                {t('travel.runs')}
            </h2>
            <p className="max-w-prose text-sm text-muted-foreground">
                {t('travel.runs_note')}
            </p>
            {runs.length > 0 && (
                <DataTable
                    caption={t('travel.runs')}
                    rows={runs}
                    rowKey={({ id }) => id}
                    columns={[
                        {
                            header: t('travel.started_at'),
                            cell: ({ started_at, in_peak }) => (
                                <>
                                    <span className="whitespace-nowrap">
                                        {moment(started_at)}
                                    </span>
                                    {in_peak && (
                                        <span className="block text-muted-foreground">
                                            {t('travel.in_peak')}
                                        </span>
                                    )}
                                </>
                            ),
                        },
                        {
                            header: t('travel.mode'),
                            cell: ({ mode }) => t(`travel.mode_${mode}`),
                        },
                        {
                            header: t('travel.minutes'),
                            cell: ({ minutes }) =>
                                tn('travel.count_minutes', minutes),
                        },
                        {
                            header: t('travel.note'),
                            cell: ({ note }) =>
                                note && (
                                    <span className="min-w-0 break-words">
                                        {note}
                                    </span>
                                ),
                        },
                        {
                            header: t('travel.entered_by'),
                            cell: ({ by }) => <EnteredBy name={by} />,
                        },
                        {
                            header: t('common.actions'),
                            hideHeader: true,
                            align: 'right',
                            cell: (run) => (
                                <RowButtons>
                                    <DeleteButton
                                        what={moment(run.started_at)}
                                        onClick={() => setDialog(run)}
                                    />
                                </RowButtons>
                            ),
                        },
                    ]}
                />
            )}
            <Button variant="outline" onClick={() => setDialog('add')}>
                <Timer aria-hidden />
                {t('travel.run_add')}
            </Button>

            <Dialog
                open={dialog !== null}
                onOpenChange={(open) => !open && close()}
            >
                <DialogContent>
                    {dialog === 'add' ? (
                        <RunForm way={way} usual={usual} onClose={close} />
                    ) : (
                        dialog && (
                            <DeleteQuestion
                                question={t('travel.run_delete_question', {
                                    moment: moment(dialog.started_at),
                                })}
                                answer={t('travel.run_delete')}
                                form={TravelRunController.destroy.form(
                                    dialog.id,
                                )}
                                onClose={close}
                            />
                        )
                    )}
                </DialogContent>
            </Dialog>
        </section>
    );
}

/** Goes inside a dialog. */
function RunForm({
    way,
    usual,
    onClose,
}: Pick<Props, 'way' | 'usual'> & { onClose: () => void }) {
    return (
        <>
            <DialogTitle>{t('travel.run_add')}</DialogTitle>
            <DialogDescription>{t('travel.door_to_door')}</DialogDescription>
            <Form
                {...TravelRunController.store.form(way)}
                options={stay}
                onSuccess={onClose}
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <FocusFirstError errors={errors} />
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field label={t('travel.mode')} error={errors.mode}>
                                {(control) => (
                                    <Select
                                        {...control}
                                        name="mode"
                                        defaultValue={usual}
                                    >
                                        {MODES.map((mode) => (
                                            <option key={mode} value={mode}>
                                                {t(`travel.mode_${mode}`)}
                                            </option>
                                        ))}
                                    </Select>
                                )}
                            </Field>
                            <Field
                                label={t('travel.started_at')}
                                error={errors.started_at}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        type="datetime-local"
                                        name="started_at"
                                        required
                                    />
                                )}
                            </Field>
                        </div>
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
                                    required
                                    min={1}
                                    max={300}
                                    autoComplete="off"
                                />
                            )}
                        </Field>
                        <Field
                            label={t('travel.note')}
                            hint={t('travel.private_hint')}
                            error={errors.note}
                            optional
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    name="note"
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
