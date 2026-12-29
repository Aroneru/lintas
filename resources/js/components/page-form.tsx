import { Form, Link, router } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { ComponentProps, ReactNode } from 'react';
import { ConflictNotice } from '@/components/conflict-notice';
import { FocusFirstError } from '@/components/field';
import { LeaveWarning } from '@/components/leave-warning';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';

type FormProps = ComponentProps<typeof Form<Record<string, string>>>;

/**
 * A form that fills a page. It goes to the first field with an error, asks
 * before someone leaves without saving, and never overwrites what someone else
 * has changed meanwhile.
 */
export function PageForm({
    form,
    transform,
    version,
    cancel,
    className = 'grid gap-8',
    children,
}: {
    /** Where it goes, such as RoomController.store.form(). */
    form: Pick<FormProps, 'action' | 'method'>;
    transform?: FormProps['transform'];
    /** When this was last saved. Undefined for something new. */
    version: string | undefined;
    /** For people who don't want to save. */
    cancel: NonNullable<InertiaLinkProps['href']>;
    className?: string;
    children: (errors: Partial<Record<string, string>>) => ReactNode;
}) {
    return (
        <Form
            // Start again after loading the latest data.
            key={version}
            {...form}
            transform={transform}
            options={{ preserveScroll: true }}
            className={className}
        >
            {({ errors, processing, isDirty }) => (
                <>
                    <FocusFirstError errors={errors} />
                    <LeaveWarning when={isDirty && !processing} />
                    {errors.version && (
                        <ConflictNotice
                            message={errors.version}
                            onReload={() => router.reload()}
                        />
                    )}
                    {version && (
                        <input type="hidden" name="version" value={version} />
                    )}
                    {children(errors)}
                    <div className="flex flex-wrap gap-2 border-t pt-4">
                        <Button type="submit" disabled={processing}>
                            {t('common.save')}
                        </Button>
                        <Button variant="secondary" asChild>
                            <Link href={cancel}>{t('common.cancel')}</Link>
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
