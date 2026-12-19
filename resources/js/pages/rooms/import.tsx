import { Form, Head, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode, RefObject } from 'react';
import RoomImportController from '@/actions/App/Http/Controllers/Rooms/RoomImportController';
import { ChangeList } from '@/components/change-list';
import { DataTable } from '@/components/data-table';
import { Field, FocusFirstError } from '@/components/field';
import { Notice } from '@/components/notice';
import { PageHeader } from '@/components/page-header';
import { RoomCode, RoomPlace } from '@/components/rooms/room-code';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { changesInWords } from '@/lib/changes';
import type { Change } from '@/lib/changes';
import { number } from '@/lib/format';
import { t, tn } from '@/lib/i18n';
import { roomFields } from '@/rooms/fields';
import type { Room } from '@/rooms/types';
import { index } from '@/routes/rooms';
import { show, template } from '@/routes/rooms/import';

type CheckedFile = {
    name: string;
    /** Stands for exactly these changes, so nobody saves others by accident. */
    fingerprint: string;
    /** Columns of the file that aren't in the template. */
    unused: string[];
    new_facilities: string[];
    /** How many rows. The lists below stop after a while. */
    wrong: number;
    created: number;
    updated: number;
    same: number;
    errors: { line: number; code: string; column: string; message: string }[];
    rooms: (Pick<Room, 'code' | 'floor' | 'capacity' | 'type'> & {
        building: string;
        campus: string;
    })[];
    changes: (Pick<Room, 'code' | 'synthetic'> & { changes: Change[] })[];
};

export default function ImportRooms({ file }: { file: CheckedFile | null }) {
    const { errors } = usePage().props;
    const sent = useRef(false);
    const heading = useRef<HTMLHeadingElement>(null);
    const input = useRef<HTMLInputElement>(null);

    // Every answer of the server brings a new `file`. The button that asked
    // for it is often gone by then, so focus moves to the answer. The form
    // itself takes care of a file that can't be read.
    useEffect(() => {
        if (sent.current) {
            sent.current = false;
            if (!errors.file) {
                (heading.current ?? input.current)?.focus();
            }
        }
    }, [file, errors.file]);

    const form = {
        options: { preserveState: true, preserveScroll: true },
        onStart: () => {
            sent.current = true;
        },
    };

    return (
        <div className="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-6">
            <Head title={t('import.title')} />
            <PageHeader
                title={t('import.title')}
                description={file ? undefined : t('import.intro')}
            />

            {file === null ? (
                <Steps>
                    <UploadForm {...form} input={input} />
                </Steps>
            ) : (
                <section aria-labelledby="result" className="space-y-5">
                    {errors.fingerprint && (
                        <Notice role="alert">{errors.fingerprint}</Notice>
                    )}
                    <h2
                        id="result"
                        ref={heading}
                        tabIndex={-1}
                        aria-describedby="summary"
                        className="text-lg font-semibold break-words"
                    >
                        {t('import.result', { name: file.name })}
                    </h2>

                    {file.wrong > 0 ? (
                        <>
                            <Notice id="summary">
                                {tn('import.wrong', file.wrong)}
                            </Notice>
                            <UnusedColumns file={file} />
                            <UploadForm {...form} input={input} />
                            <Mistakes file={file} />
                        </>
                    ) : (
                        <>
                            <Summary file={file} />
                            <div className="flex flex-wrap gap-2">
                                {file.created + file.updated > 0 && (
                                    <SaveForm {...form} file={file} />
                                )}
                                <Form
                                    {...RoomImportController.destroy.form()}
                                    {...form}
                                >
                                    {({ processing }) => (
                                        <Button
                                            type="submit"
                                            variant="secondary"
                                            disabled={processing}
                                        >
                                            {t('import.other_file')}
                                        </Button>
                                    )}
                                </Form>
                            </div>
                            <ChangedRooms file={file} />
                            <NewRooms file={file} />
                        </>
                    )}
                </section>
            )}
        </div>
    );
}

type FormProps = Pick<
    Parameters<typeof Form>[0],
    'options' | 'onStart' | 'className'
>;

/** How it works, for someone without a file. */
function Steps({ children }: { children: ReactNode }) {
    return (
        <ol className="max-w-prose space-y-6 [counter-reset:step]">
            <Step>
                <p className="font-medium">{t('import.step_template')}</p>
                <div className="flex flex-wrap gap-2">
                    {(['xlsx', 'csv'] as const).map((format) => (
                        <Button key={format} variant="outline" asChild>
                            <a href={template.url(format)} download>
                                <Download aria-hidden />
                                {t(`import.template_${format}`)}
                            </a>
                        </Button>
                    ))}
                </div>
            </Step>
            <Step>
                <p>{t('import.step_fill')}</p>
            </Step>
            <Step>
                <p className="font-medium">{t('import.step_upload')}</p>
                {children}
            </Step>
        </ol>
    );
}

function Step({ children }: { children: ReactNode }) {
    return (
        <li className="relative space-y-3 pl-11 [counter-increment:step] before:absolute before:top-0 before:left-0 before:flex before:size-7 before:items-center before:justify-center before:rounded-full before:border-[3px] before:border-primary before:text-sm before:font-semibold before:tabular-nums before:content-[counter(step)] not-last:after:absolute not-last:after:top-8 not-last:after:-bottom-5 not-last:after:left-[0.8125rem] not-last:after:w-[3px] not-last:after:bg-primary/35">
            {children}
        </li>
    );
}

function UploadForm({
    input,
    ...form
}: FormProps & { input: RefObject<HTMLInputElement | null> }) {
    const [name, setName] = useState('');

    return (
        <Form
            {...RoomImportController.store.form()}
            {...form}
            // Browsers refuse to send a file that was changed after it was
            // chosen. So it has to be chosen again, also to fix a mistake.
            resetOnSuccess
            resetOnError
            className="space-y-3"
        >
            {({ errors, processing }) => (
                <>
                    <FocusFirstError errors={errors} />
                    <Field
                        label={t('import.file')}
                        hint={t('import.file_hint')}
                        error={errors.file && `${name}: ${errors.file}`}
                        className="max-w-md"
                    >
                        {(control) => (
                            <Input
                                {...control}
                                ref={input}
                                type="file"
                                name="file"
                                accept=".xlsx,.csv"
                                required
                                onChange={({ target }) => {
                                    const chosen = target.files?.[0];
                                    if (chosen) {
                                        setName(chosen.name);
                                    }
                                }}
                            />
                        )}
                    </Field>
                    <Button type="submit" disabled={processing}>
                        {processing && <Spinner />}
                        {processing ? t('import.checking') : t('import.check')}
                    </Button>
                </>
            )}
        </Form>
    );
}

function SaveForm({ file, ...form }: FormProps & { file: CheckedFile }) {
    return (
        <Form {...RoomImportController.update.form()} {...form}>
            {({ processing }) => (
                <>
                    <input
                        type="hidden"
                        name="fingerprint"
                        value={file.fingerprint}
                    />
                    <Button type="submit" disabled={processing}>
                        {processing && <Spinner />}
                        {tn('import.save', file.created + file.updated)}
                    </Button>
                </>
            )}
        </Form>
    );
}

function Summary({ file }: { file: CheckedFile }) {
    const counts = [
        file.updated > 0 && tn('import.update', file.updated),
        file.created > 0 && tn('import.create', file.created),
    ].filter(Boolean);

    return (
        <>
            <p id="summary">
                {counts.length === 0 ? (
                    t('import.nothing')
                ) : (
                    <>
                        {counts.join(', ')}.{' '}
                        {file.same > 0 && tn('import.same', file.same)}
                    </>
                )}
            </p>
            {file.new_facilities.length > 0 && (
                <Notice>
                    {t('import.new_facilities', {
                        names: file.new_facilities.join(', '),
                    })}
                </Notice>
            )}
            <UnusedColumns file={file} />
        </>
    );
}

function UnusedColumns({ file }: { file: CheckedFile }) {
    return file.unused.length > 0 ? (
        <p className="text-sm break-words text-muted-foreground">
            {t('import.unused_columns', { columns: file.unused.join(', ') })}
        </p>
    ) : null;
}

function Mistakes({ file }: { file: CheckedFile }) {
    const rows = new Set(file.errors.map(({ line }) => line)).size;

    return (
        <div className="space-y-2">
            <DataTable
                caption={t('import.problem')}
                rows={file.errors}
                rowKey={({ line, column }) => `${line} ${column}`}
                columns={[
                    {
                        header: t('import.row'),
                        cell: ({ line }) => (
                            <span className="font-medium tabular-nums">
                                {/* On a phone the headings are gone. */}
                                <span className="@2xl:hidden">
                                    {t('import.row')}{' '}
                                </span>
                                {line}
                            </span>
                        ),
                    },
                    {
                        header: t('rooms.code'),
                        cell: ({ code }) =>
                            code && <span className="plate">{code}</span>,
                    },
                    {
                        header: t('import.column'),
                        cell: ({ column }) => column,
                    },
                    {
                        header: t('import.problem'),
                        cell: ({ message }) => (
                            <span className="min-w-0 break-words">
                                {message}
                            </span>
                        ),
                    },
                ]}
            />
            <More count={file.wrong - rows} />
        </div>
    );
}

function ChangedRooms({ file }: { file: CheckedFile }) {
    return file.updated > 0 ? (
        <section className="space-y-2">
            <h3 className="font-semibold">
                {tn('import.update', file.updated)}
            </h3>
            <DataTable
                caption={tn('import.update', file.updated)}
                rows={file.changes}
                rowKey={({ code }) => code}
                columns={[
                    {
                        header: t('rooms.code'),
                        cell: (room) => <RoomCode {...room} />,
                    },
                    {
                        header: t('import.changes'),
                        cell: ({ changes }) => (
                            <ChangeList
                                changes={changesInWords(roomFields, changes)}
                            />
                        ),
                    },
                ]}
            />
            <More count={file.updated - file.changes.length} />
        </section>
    ) : null;
}

function NewRooms({ file }: { file: CheckedFile }) {
    return file.created > 0 ? (
        <section className="space-y-2">
            <h3 className="font-semibold">
                {tn('import.create', file.created)}
            </h3>
            <DataTable
                caption={tn('import.create', file.created)}
                rows={file.rooms}
                rowKey={({ code }) => code}
                columns={[
                    {
                        header: t('rooms.code'),
                        cell: ({ code }) => (
                            <span className="plate">{code}</span>
                        ),
                    },
                    {
                        header: t('rooms.building'),
                        cell: (room) => <RoomPlace {...room} />,
                    },
                    {
                        header: t('rooms.type'),
                        cell: ({ type }) => t(`rooms.type_${type}`),
                    },
                    {
                        header: t('rooms.capacity'),
                        align: 'right',
                        cell: ({ capacity }) => number(capacity),
                    },
                ]}
            />
            <More count={file.created - file.rooms.length} />
        </section>
    ) : null;
}

/** The server only sends the first part of a long list. */
function More({ count }: { count: number }) {
    return count > 0 ? (
        <p className="text-sm text-muted-foreground">
            {t('import.more', { count: number(count) })}
        </p>
    ) : null;
}

ImportRooms.layout = () => ({
    breadcrumbs: [
        { title: t('rooms.title'), href: index() },
        { title: t('import.title'), href: show() },
    ],
});
