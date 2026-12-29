import { Form } from '@inertiajs/react';
import { useState } from 'react';
import type { ComponentProps, ReactNode, RefObject } from 'react';
import { Field, FocusFirstError } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';

/** Sends a file to the server, which says what is in it. */
export function UploadForm({
    label,
    input,
    children,
    ...form
}: Pick<
    ComponentProps<typeof Form>,
    'action' | 'method' | 'options' | 'onStart'
> & {
    /** What kind of file this is. */
    label: string;
    input: RefObject<HTMLInputElement | null>;
    /** Other fields, above the file. */
    children?: (errors: Partial<Record<string, string>>) => ReactNode;
}) {
    const [name, setName] = useState('');

    return (
        <Form
            {...form}
            // Browsers refuse to send a file that was changed after it was
            // chosen. So it has to be chosen again, also to fix a mistake.
            resetOnSuccess={['file']}
            resetOnError={['file']}
            className="max-w-md space-y-4"
        >
            {({ errors, processing }) => (
                <>
                    <FocusFirstError errors={errors} />
                    {children?.(errors)}
                    <Field
                        label={label}
                        hint={t('import.file_hint')}
                        error={errors.file && `${name}: ${errors.file}`}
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
