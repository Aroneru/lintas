import { Form } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import type { ComponentProps } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { t } from '@/lib/i18n';

/** The button that deletes what a page is about, after a question. */
export function DeleteDialog({
    question,
    note,
    answer,
    form,
}: {
    /** Such as "Hapus ruang SIN-CLB-A1.01?" */
    question: string;
    /** What else happens. */
    note: string;
    /** The button for yes, such as "Hapus ruang". */
    answer: string;
    /** Such as RoomController.destroy.form(1). */
    form: Pick<ComponentProps<typeof Form>, 'action' | 'method'>;
}) {
    return (
        <Dialog>
            <DialogTrigger>
                <Button variant="ghost">
                    <Trash2 aria-hidden />
                    {t('common.delete')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{question}</DialogTitle>
                <DialogDescription>{note}</DialogDescription>
                <Form {...form} className="grid gap-4">
                    {({ processing, errors }) => (
                        <>
                            {/* Why it can't be deleted, if so. */}
                            <div role="alert">
                                <InputError
                                    message={Object.values(errors)[0]}
                                />
                            </div>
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
            </DialogContent>
        </Dialog>
    );
}
