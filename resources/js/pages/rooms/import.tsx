import { Form, Head, usePage } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import RoomImportController from '@/actions/App/Http/Controllers/Rooms/RoomImportController';
import { ChangeList } from '@/components/change-list';
import { DataTable } from '@/components/data-table';
import { Mistakes, More, UnusedColumns } from '@/components/import/result';
import { Steps } from '@/components/import/steps';
import { UploadForm } from '@/components/import/upload-form';
import { useAnswer } from '@/components/import/use-answer';
import { Notice } from '@/components/notice';
import { PageHeader } from '@/components/page-header';
import { RoomCode, RoomPlace } from '@/components/rooms/room-code';
import { Button } from '@/components/ui/button';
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
    errors: ComponentProps<typeof Mistakes>['errors'];
    rooms: (Pick<Room, 'code' | 'floor' | 'capacity' | 'type'> & {
        building: string;
        campus: string;
    })[];
    changes: (Pick<Room, 'code' | 'synthetic'> & { changes: Change[] })[];
};

export default function ImportRooms({ file }: { file: CheckedFile | null }) {
    const { errors } = usePage().props;
    const { heading, input, form } = useAnswer(file);
    const upload = (
        <UploadForm
            {...RoomImportController.store.form()}
            {...form}
            label={t('import.file')}
            input={input}
        />
    );

    return (
        <div className="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-6">
            <Head title={t('import.title')} />
            <PageHeader
                title={t('import.title')}
                description={file ? undefined : t('import.intro')}
            />

            {file === null ? (
                <Steps
                    template={(format) => template.url(format)}
                    fill={t('import.step_fill')}
                >
                    {upload}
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
                            <UnusedColumns columns={file.unused} />
                            {upload}
                            <Mistakes
                                errors={file.errors}
                                wrong={file.wrong}
                                code={t('rooms.code')}
                                codeClassName="plate"
                            />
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

function SaveForm({
    file,
    ...form
}: Pick<ComponentProps<typeof Form>, 'options' | 'onStart'> & {
    file: CheckedFile;
}) {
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
            <UnusedColumns columns={file.unused} />
        </>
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

ImportRooms.layout = () => ({
    breadcrumbs: [
        { title: t('rooms.title'), href: index() },
        { title: t('import.title'), href: show() },
    ],
});
