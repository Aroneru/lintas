import { Form, usePoll } from '@inertiajs/react';
import { CircleX, RotateCw } from 'lucide-react';
import AuditController from '@/actions/App/Http/Controllers/Schedules/AuditController';
import { Notice } from '@/components/notice';
import { Button } from '@/components/ui/button';
import { moment } from '@/lib/format';
import { t } from '@/lib/i18n';
import { resultInWords, stateInWords } from '@/schedules/audits';
import type { AuditResult, AuditState } from '@/schedules/types';

/**
 * When a schedule was checked, how far the next check is, and the button for
 * one. It keeps its height, so nothing below moves when a check starts or ends.
 */
export function AuditBar({
    schedule,
    audit,
    result,
    refresh,
}: {
    /** Its id. */
    schedule: number;
    audit: AuditState;
    result: AuditResult | null;
    /** What else on the page changes when a check is done. */
    refresh: string[];
}) {
    const isBusy = audit?.status === 'waiting' || audit?.status === 'running';
    const hasFailed = audit?.status === 'failed';

    return (
        <div className="space-y-3">
            <div className="relative flex min-h-16 flex-wrap items-center justify-between gap-x-6 gap-y-2 border-b py-3 text-sm">
                <p role="status">
                    {result && (
                        <>
                            {t('audits.done', { date: moment(result.at) })}
                            {/* For people who don't see the result appear. */}
                            <span className="sr-only">
                                : {resultInWords(result)}.
                            </span>
                        </>
                    )}{' '}
                    {audit?.status !== 'done' && (
                        <span className="block font-medium sm:inline sm:not-first:ml-3">
                            {hasFailed && (
                                <CircleX
                                    className="mr-1.5 inline size-4 align-[-0.2em] text-destructive"
                                    aria-hidden
                                />
                            )}
                            {stateInWords(audit)}
                        </span>
                    )}
                </p>
                <Form
                    {...AuditController.store.form(schedule)}
                    options={{ preserveScroll: true, preserveState: true }}
                >
                    {({ processing }) => (
                        <Button
                            type="submit"
                            variant="secondary"
                            disabled={processing || (isBusy && !audit.late)}
                        >
                            <RotateCw aria-hidden />
                            {t(
                                audit === null
                                    ? 'audits.start'
                                    : 'audits.again',
                            )}
                        </Button>
                    )}
                </Form>
                {isBusy && <Progress audit={audit} refresh={refresh} />}
            </div>
            {audit?.late && (
                <Notice>
                    {t('audits.late')}{' '}
                    <code className="font-semibold">
                        php artisan queue:work
                    </code>
                </Notice>
            )}
            {result?.outdated && <Notice>{t('audits.outdated')}</Notice>}
            {isBusy && result === null && (
                <p className="text-muted-foreground">{t('audits.soon')}</p>
            )}
        </div>
    );
}

/** Asks the server every two seconds, for as long as this is on the page. */
function Progress({
    audit,
    refresh,
}: {
    audit: NonNullable<AuditState>;
    refresh: string[];
}) {
    usePoll(2000, { only: ['audit', 'result', ...refresh] });

    return (
        <progress
            aria-label={t('audits.progress')}
            max={100}
            // Without a value while nothing has happened yet.
            value={audit.status === 'running' ? audit.progress : undefined}
            className="absolute inset-x-0 -bottom-2 w-full"
        />
    );
}
