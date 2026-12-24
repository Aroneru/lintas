import { Form, router } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';
import { ConflictNotice } from '@/components/conflict-notice';
import { Button } from '@/components/ui/button';
import {
    DialogClose,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { moment } from '@/lib/format';
import { t } from '@/lib/i18n';

/*
 * What the lists of times set by hand and of measurements have in common.
 */

/** From one zone to another. */
export type Way = [from: number, to: number];

/** So people stay where they are, with what they typed when something is wrong. */
export const stay = { preserveScroll: true, preserveState: true };

/** Shows the latest data instead of what someone else has changed. */
export function loadLatest(close: () => void): void {
    close();
    router.reload();
}

/** The person who entered something, and when. */
export function EnteredBy({
    name,
    at,
}: {
    /** Null when that account is gone. */
    name: string | null;
    /** Only where it says something new. */
    at?: string;
}) {
    return (
        <span className="min-w-0 break-words">
            {name ?? t('log.deleted_account')}
            {at && (
                <span className="block whitespace-nowrap text-muted-foreground">
                    {moment(at)}
                </span>
            )}
        </span>
    );
}

/** The buttons at the end of a row. */
export function RowButtons({ children }: { children: ReactNode }) {
    return (
        <span className="inline-flex gap-1 @max-2xl:mt-2 @max-2xl:-ml-2.5">
            {children}
        </span>
    );
}

export function DeleteButton({
    what,
    onClick,
}: {
    /** Only for screen readers, where people can't see the row. */
    what: string;
    onClick: () => void;
}) {
    return (
        <Button variant="ghost" size="sm" onClick={onClick}>
            <Trash2 aria-hidden />
            {t('common.delete')}
            <span className="sr-only">{what}</span>
        </Button>
    );
}

/** Goes inside a dialog. */
export function DeleteQuestion({
    question,
    answer,
    form,
    onClose,
}: {
    question: string;
    answer: string;
    form: Pick<ComponentProps<typeof Form>, 'action' | 'method'>;
    onClose: () => void;
}) {
    return (
        <>
            <DialogTitle>{question}</DialogTitle>
            <DialogDescription>{t('travel.delete_effect')}</DialogDescription>
            <Form
                {...form}
                options={stay}
                onSuccess={onClose}
                className="grid gap-4"
            >
                {({ processing, errors }) => (
                    <>
                        {errors.version && (
                            <ConflictNotice
                                message={errors.version}
                                onReload={() => loadLatest(onClose)}
                            />
                        )}
                        <DialogFooter>
                            <DialogClose>
                                <Button type="button" variant="secondary">
                                    {t('common.cancel')}
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={processing}
                            >
                                {answer}
                            </Button>
                        </DialogFooter>
                    </>
                )}
            </Form>
        </>
    );
}
