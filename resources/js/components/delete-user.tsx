import { Form } from '@inertiajs/react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import { Field, FocusFirstError } from '@/components/field';
import Heading from '@/components/heading';
import PasswordInput from '@/components/password-input';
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

export default function DeleteUser() {
    return (
        <div className="space-y-4">
            <Heading
                variant="small"
                title={t('delete_account.title')}
                description={t('delete_account.intro')}
            />

            <Dialog>
                <DialogTrigger asChild>
                    <Button variant="destructive">
                        {t('delete_account.title')}
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogTitle>{t('delete_account.question')}</DialogTitle>
                    <DialogDescription>
                        {t('delete_account.details')}
                    </DialogDescription>

                    <Form
                        {...ProfileController.destroy.form()}
                        options={{ preserveScroll: true }}
                        resetOnSuccess
                        className="grid gap-6"
                    >
                        {({ processing, errors }) => (
                            <>
                                <FocusFirstError errors={errors} />

                                <Field
                                    label={t('login.password')}
                                    error={errors.password}
                                >
                                    {(control) => (
                                        <PasswordInput
                                            {...control}
                                            name="password"
                                            required
                                            autoComplete="current-password"
                                        />
                                    )}
                                </Field>

                                <DialogFooter>
                                    <DialogClose asChild>
                                        <Button
                                            type="button"
                                            variant="secondary"
                                        >
                                            {t('common.cancel')}
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={processing}
                                    >
                                        {t('delete_account.title')}
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
