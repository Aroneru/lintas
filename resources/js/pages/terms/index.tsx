import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { DataTable } from '@/components/data-table';
import { PageHeader } from '@/components/page-header';
import { RulesTabs } from '@/components/rules-tabs';
import { Button } from '@/components/ui/button';
import { day, days, number } from '@/lib/format';
import { t } from '@/lib/i18n';
import { edit as rules } from '@/routes/rules';
import { create, edit, index } from '@/routes/terms';
import type { TermDates } from '@/schedules/types';

type Term = TermDates & {
    id: number;
    name: string;
    /** How many it has. */
    schedules: number;
};

export default function Terms({
    terms,
}: {
    /** The latest first. */
    terms: Term[];
}) {
    return (
        <div className="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-6">
            <Head title={t('terms.title')} />
            <PageHeader title={t('terms.title')} description={t('terms.intro')}>
                <Button asChild>
                    <Link href={create()}>
                        <Plus aria-hidden />
                        {t('terms.add')}
                    </Link>
                </Button>
            </PageHeader>
            <RulesTabs />

            {terms.length === 0 ? (
                <p className="text-muted-foreground">{t('terms.none_yet')}</p>
            ) : (
                <DataTable
                    caption={t('terms.title')}
                    rows={terms}
                    rowKey={({ id }) => id}
                    columns={[
                        {
                            header: t('terms.name'),
                            cell: ({ id, name }) => (
                                <Link
                                    href={edit(id)}
                                    className="inline-block font-medium break-words underline-offset-4 hover:underline pointer-coarse:py-1"
                                >
                                    {name}
                                </Link>
                            ),
                        },
                        {
                            header: t('terms.starts_on'),
                            cell: ({ starts_on }) => day(starts_on),
                        },
                        {
                            header: t('terms.midterms'),
                            cell: ({ midterm_from, midterm_until }) =>
                                days(midterm_from, midterm_until),
                        },
                        {
                            header: t('terms.finals'),
                            cell: ({ finals_from, finals_until }) =>
                                days(finals_from, finals_until),
                        },
                        {
                            header: t('schedules.title'),
                            align: 'right',
                            cell: ({ schedules }) => number(schedules),
                        },
                    ]}
                />
            )}
        </div>
    );
}

Terms.layout = () => ({
    breadcrumbs: [
        { title: t('rules.title'), href: rules() },
        { title: t('terms.title'), href: index() },
    ],
});
