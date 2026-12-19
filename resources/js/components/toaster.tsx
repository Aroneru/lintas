import { router } from '@inertiajs/react';
import { CircleAlert, CircleCheck, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { FlashToast } from '@/types';

type Message = FlashToast & { id: number };

/** Long enough to read two lines twice. */
const VISIBLE_MS = 7000;

/**
 * Short messages after something was saved, or when it couldn't be. They stay
 * when another page opens. Screen readers announce them, because this part is
 * always on the page, also when it is empty.
 */
export function Toaster() {
    const [messages, setMessages] = useState<Message[]>([]);
    const lastId = useRef(0);
    const list = useRef<HTMLUListElement>(null);
    const cameFrom = useRef<EventTarget | null>(null);

    useEffect(() => {
        const add = (toast: FlashToast) => {
            lastId.current += 1;
            const message = { ...toast, id: lastId.current };
            setMessages((current) => [...current.slice(-2), message]);
        };
        const stopFlash = router.on('flash', (event) => {
            const { toast } = event.detail.flash;

            if (toast) {
                add(toast);
            }
        });
        // Otherwise nothing at all would happen after pressing a button.
        const stopOffline = router.on('networkError', (event) => {
            event.preventDefault();
            add({ type: 'error', message: t('errors.offline') });
        });

        return () => {
            stopFlash();
            stopOffline();
        };
    }, []);

    const remove = (id: number) =>
        setMessages((current) => current.filter((m) => m.id !== id));

    /** The button that had focus disappears, so focus goes to the next one. */
    const close = (id: number) => {
        const buttons = [...(list.current?.querySelectorAll('button') ?? [])];
        const next = buttons.find((button) => button.value !== String(id));
        remove(id);

        if (next) {
            next.focus();
        } else if (cameFrom.current instanceof HTMLElement) {
            cameFrom.current.focus({ preventScroll: true });
        }
    };

    return (
        <section
            aria-label={t('common.messages')}
            aria-live="polite"
            aria-atomic={false}
            className="pointer-events-none fixed inset-x-4 bottom-[max(1rem,env(safe-area-inset-bottom))] z-50 sm:left-auto sm:w-96"
        >
            <ul
                ref={list}
                className="space-y-2"
                onFocus={(event) => {
                    if (!event.currentTarget.contains(event.relatedTarget)) {
                        cameFrom.current = event.relatedTarget;
                    }
                }}
            >
                {messages.map((message) => (
                    <Toast
                        key={message.id}
                        message={message}
                        onTimeUp={() => remove(message.id)}
                        onClose={() => close(message.id)}
                    />
                ))}
            </ul>
        </section>
    );
}

function Toast({
    message,
    onTimeUp,
    onClose,
}: {
    message: Message;
    onTimeUp: () => void;
    onClose: () => void;
}) {
    const [held, setHeld] = useState(false);
    const isError = message.type === 'error';
    const Icon = isError ? CircleAlert : CircleCheck;

    useEffect(() => {
        // What went wrong stays until someone closes it.
        if (isError || held) {
            return;
        }

        const timer = window.setTimeout(onTimeUp, VISIBLE_MS);

        return () => window.clearTimeout(timer);
    }, [isError, held, onTimeUp]);

    return (
        <li
            onPointerEnter={() => setHeld(true)}
            onPointerLeave={() => setHeld(false)}
            onFocus={() => setHeld(true)}
            onBlur={() => setHeld(false)}
            className="pointer-events-auto flex items-start gap-3 rounded-lg border bg-popover p-3 text-sm text-popover-foreground shadow-lg transition-opacity duration-150 starting:opacity-0"
        >
            <Icon
                aria-hidden
                className={cn(
                    'mt-0.5 size-4 shrink-0',
                    isError ? 'text-destructive' : 'text-primary',
                )}
            />
            <p className="min-w-0 flex-1 break-words">{message.message}</p>
            <button
                type="button"
                value={message.id}
                onClick={onClose}
                className="-m-1.5 rounded-md p-2 text-muted-foreground hover:text-foreground pointer-coarse:p-3"
            >
                <X aria-hidden className="size-4" />
                <span className="sr-only">{t('common.close')}</span>
            </button>
        </li>
    );
}
