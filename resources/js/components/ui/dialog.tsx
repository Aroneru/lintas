import { Slot } from '@radix-ui/react-slot';
import { X } from 'lucide-react';
import { createContext, use, useId, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { Modal } from '@/components/ui/modal';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type DialogState = {
    open: boolean;
    setOpen: (open: boolean) => void;
    id: string;
};

const DialogContext = createContext<DialogState | null>(null);

function useDialog(): DialogState {
    const dialog = use(DialogContext);

    if (!dialog) {
        throw new Error('This has to be inside a Dialog.');
    }

    return dialog;
}

/**
 * A question or a short form over the page. It remembers by itself whether it
 * is open, unless you pass `open`. A click next to it doesn't close it, so
 * nobody loses what they typed.
 */
function Dialog({
    open,
    onOpenChange,
    children,
}: {
    open?: boolean;
    onOpenChange?: (open: boolean) => void;
    children: ReactNode;
}) {
    const id = useId();
    const [ownOpen, setOwnOpen] = useState(false);

    const setOpen = (next: boolean) => {
        setOwnOpen(next);
        onOpenChange?.(next);
    };

    return (
        <DialogContext value={{ open: open ?? ownOpen, setOpen, id }}>
            {children}
        </DialogContext>
    );
}

/** Put the button that opens the dialog inside. */
function DialogTrigger({ children }: { children: ReactNode }) {
    const { open, setOpen } = useDialog();

    return (
        <Slot
            aria-haspopup="dialog"
            aria-expanded={open}
            onClick={() => setOpen(true)}
        >
            {children}
        </Slot>
    );
}

/** Put a button that closes the dialog inside. */
function DialogClose({ children }: { children: ReactNode }) {
    const { setOpen } = useDialog();

    return <Slot onClick={() => setOpen(false)}>{children}</Slot>;
}

/** Needs a DialogTitle and a DialogDescription, which screen readers read first. */
function DialogContent({
    className,
    children,
}: {
    className?: string;
    children: ReactNode;
}) {
    const { open, setOpen, id } = useDialog();

    if (!open) {
        return null;
    }

    return (
        <Modal
            aria-labelledby={`${id}-title`}
            aria-describedby={`${id}-description`}
            onClose={() => setOpen(false)}
            className={cn(
                'm-auto grid max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] gap-4 overflow-y-auto rounded-lg border bg-background p-6 text-foreground shadow-lg transition-opacity duration-150 backdrop:bg-black/70 sm:max-w-lg starting:opacity-0',
                className,
            )}
        >
            {children}
            <button
                type="button"
                onClick={() => setOpen(false)}
                className="absolute top-3 right-3 rounded-md p-1.5 text-muted-foreground hover:text-foreground pointer-coarse:p-2.5"
            >
                <X aria-hidden className="size-4" />
                <span className="sr-only">{t('common.close')}</span>
            </button>
        </Modal>
    );
}

function DialogHeader({ className, ...props }: ComponentProps<'div'>) {
    return <div className={cn('flex flex-col gap-2', className)} {...props} />;
}

function DialogFooter({ className, ...props }: ComponentProps<'div'>) {
    return (
        <div
            className={cn(
                'flex flex-col-reverse gap-2 sm:flex-row sm:justify-end',
                className,
            )}
            {...props}
        />
    );
}

function DialogTitle({ className, ...props }: ComponentProps<'h2'>) {
    const { id } = useDialog();

    return (
        <h2
            id={`${id}-title`}
            className={cn('pr-8 text-lg leading-snug font-semibold', className)}
            {...props}
        />
    );
}

function DialogDescription({ className, ...props }: ComponentProps<'p'>) {
    const { id } = useDialog();

    return (
        <p
            id={`${id}-description`}
            className={cn('text-sm text-muted-foreground', className)}
            {...props}
        />
    );
}

export {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
};
