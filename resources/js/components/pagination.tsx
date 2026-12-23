import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import type { Paginated } from '@/types';

export function Pagination({
    page,
}: {
    page: Omit<Paginated<unknown>, 'data'>;
}) {
    if (page.last_page <= 1) {
        return null;
    }

    const previous = (
        <>
            <ChevronLeft aria-hidden /> {t('common.previous')}
        </>
    );
    const next = (
        <>
            {t('common.next')} <ChevronRight aria-hidden />
        </>
    );

    return (
        <nav
            aria-label={t('common.pages')}
            className="flex items-center justify-between gap-4"
        >
            {page.prev_page_url ? (
                <Button variant="outline" asChild>
                    <Link href={page.prev_page_url}>{previous}</Link>
                </Button>
            ) : (
                <Button variant="outline" disabled>
                    {previous}
                </Button>
            )}
            <p className="text-sm text-muted-foreground">
                {t('common.page_of', {
                    page: page.current_page,
                    pages: page.last_page,
                })}
            </p>
            {page.next_page_url ? (
                <Button variant="outline" asChild>
                    <Link href={page.next_page_url}>{next}</Link>
                </Button>
            ) : (
                <Button variant="outline" disabled>
                    {next}
                </Button>
            )}
        </nav>
    );
}
