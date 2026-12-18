import { router } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';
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

export function DeletePlace({
    button,
    title,
    note,
    route,
}: {
    button: string;
    title: string;
    note: string;
    route: { url: string; method: 'delete' };
}) {
    const [open, setOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [error, setError] = useState<string>();

    const remove = () =>
        router.visit(route, {
            only: ['campus', 'places'],
            preserveScroll: true,
            preserveState: true,
            onStart: () => setDeleting(true),
            onFinish: () => setDeleting(false),
            onError: (errors) => setError(Object.values(errors)[0]),
            onSuccess: () => setOpen(false),
        });

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                setError(undefined);
            }}
        >
            <DialogTrigger asChild>
                <Button variant="ghost" size="sm">
                    <Trash2 aria-hidden />
                    {button}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>{note}</DialogDescription>
                <div role="alert">
                    <InputError message={error} />
                </div>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="secondary">
                            {t('common.cancel')}
                        </Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        disabled={deleting}
                        onClick={remove}
                    >
                        {t('common.delete')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
