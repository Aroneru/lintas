import { Form, Head, Link, usePage } from '@inertiajs/react';
import { CalendarX2, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import RoomBlockController from '@/actions/App/Http/Controllers/Rooms/RoomBlockController';
import RoomController from '@/actions/App/Http/Controllers/Rooms/RoomController';
import { Facts } from '@/components/facts';
import { Field, FocusFirstError } from '@/components/field';
import InputError from '@/components/input-error';
import { placeUrl } from '@/components/map/place-link';
import { Notice } from '@/components/notice';
import { PageHeader } from '@/components/page-header';
import { RoomCode, SyntheticNote } from '@/components/rooms/room-code';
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
import { Input } from '@/components/ui/input';
import { shortName } from '@/lib/campus';
import { period } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import type { Block, RoomDetails } from '@/rooms/types';
import { edit, index, show } from '@/routes/rooms';

export default function ShowRoom({ room }: { room: RoomDetails }) {
    const { can } = usePage().props.auth;
    const { building } = room;

    return (
        <div className="mx-auto w-full max-w-3xl space-y-6 p-4 sm:p-6">
            <Head title={room.code} />

            <PageHeader title={<RoomCode {...room} />}>
                {can.manageRooms && (
                    <>
                        <Button variant="secondary" asChild>
                            <Link href={edit(room.id)}>
                                <Pencil aria-hidden />
                                {t('common.edit')}
                            </Link>
                        </Button>
                        <DeleteRoom room={room} />
                    </>
                )}
            </PageHeader>

            {room.synthetic && <SyntheticNote />}

            {room.status !== 'active' && (
                <Notice>{t(`rooms.status_${room.status}`)}</Notice>
            )}

            <Facts
                rows={[
                    {
                        label: t('rooms.building'),
                        value: (
                            <>
                                {building.name}
                                <span className="block text-muted-foreground">
                                    {t('rooms.place', {
                                        campus: shortName(building.campus.name),
                                        floor: room.floor,
                                    })}
                                </span>
                                <Link
                                    href={placeUrl(building.campus.code, {
                                        type: 'building',
                                        id: building.id,
                                    })}
                                    className="inline-block underline underline-offset-4 pointer-coarse:py-2"
                                >
                                    {t('rooms.on_map')}
                                </Link>
                            </>
                        ),
                    },
                    {
                        label: t('rooms.type'),
                        value: t(`rooms.type_${room.type}`),
                    },
                    {
                        label: t('rooms.capacity'),
                        value: tn('rooms.people', room.capacity),
                    },
                    {
                        label: t('rooms.step_free_question'),
                        value: t(`rooms.step_free_${room.step_free}`),
                    },
                    {
                        label: t('rooms.facilities'),
                        value: room.facilities.join(', ') || null,
                    },
                    {
                        label: t('rooms.aliases'),
                        value: room.aliases.join(', ') || null,
                    },
                    { label: t('rooms.managed_by'), value: room.managed_by },
                    {
                        label: t('rooms.note'),
                        value: room.note && (
                            <span className="whitespace-pre-line">
                                {room.note}
                            </span>
                        ),
                    },
                ]}
            />

            <section className="space-y-3" aria-labelledby="blocks">
                <h2 id="blocks" className="text-lg font-semibold">
                    {t('rooms.blocks')}
                </h2>
                {room.blocks.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('rooms.no_blocks')}
                    </p>
                ) : (
                    <ul className="divide-y border-y text-sm">
                        {room.blocks.map((block) => (
                            <li
                                key={block.id}
                                className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-2"
                            >
                                <span>
                                    <span className="font-medium">
                                        {period(block.starts_at, block.ends_at)}
                                    </span>
                                    <span className="block text-muted-foreground">
                                        {block.reason}
                                    </span>
                                </span>
                                {can.manageRooms && (
                                    <OpenAgain room={room} block={block} />
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                {can.manageRooms && <CloseRoom room={room} />}
            </section>
        </div>
    );
}

function DeleteRoom({ room }: { room: RoomDetails }) {
    return (
        <Dialog>
            <DialogTrigger>
                <Button variant="ghost">
                    <Trash2 aria-hidden />
                    {t('common.delete')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    {t('rooms.delete_title', { code: room.code })}
                </DialogTitle>
                <DialogDescription>{t('rooms.delete_note')}</DialogDescription>
                <Form
                    {...RoomController.destroy.form(room.id)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div role="alert">
                                <InputError message={errors.room} />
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
                                    {t('rooms.delete')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function OpenAgain({ room, block }: { room: RoomDetails; block: Block }) {
    return (
        <Form
            {...RoomBlockController.destroy.form([room.id, block.id])}
            options={{ preserveScroll: true, preserveState: true }}
        >
            {({ processing }) => (
                <Button
                    type="submit"
                    variant="ghost"
                    size="sm"
                    disabled={processing}
                >
                    {t('rooms.block_remove')}
                    <span className="sr-only">
                        {period(block.starts_at, block.ends_at)}
                    </span>
                </Button>
            )}
        </Form>
    );
}

function CloseRoom({ room }: { room: RoomDetails }) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger>
                <Button variant="outline">
                    <CalendarX2 aria-hidden />
                    {t('rooms.block_add')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('rooms.block_add')}</DialogTitle>
                <DialogDescription className="sr-only">
                    {room.code}
                </DialogDescription>
                <Form
                    {...RoomBlockController.store.form(room.id)}
                    options={{ preserveScroll: true, preserveState: true }}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <FocusFirstError errors={errors} />
                            <div className="grid gap-5 sm:grid-cols-2">
                                <Field
                                    label={t('rooms.block_starts')}
                                    error={errors.starts_at}
                                >
                                    {(control) => (
                                        <Input
                                            {...control}
                                            type="datetime-local"
                                            name="starts_at"
                                            required
                                        />
                                    )}
                                </Field>
                                <Field
                                    label={t('rooms.block_ends')}
                                    error={errors.ends_at}
                                >
                                    {(control) => (
                                        <Input
                                            {...control}
                                            type="datetime-local"
                                            name="ends_at"
                                            required
                                        />
                                    )}
                                </Field>
                            </div>
                            <Field
                                label={t('rooms.block_reason')}
                                hint={t('rooms.block_reason_hint')}
                                error={errors.reason}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        name="reason"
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
                                    {t('rooms.block_save')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

ShowRoom.layout = ({ room }: { room: RoomDetails }) => ({
    breadcrumbs: [
        { title: t('rooms.title'), href: index() },
        { title: room.code, href: show(room.id) },
    ],
});
