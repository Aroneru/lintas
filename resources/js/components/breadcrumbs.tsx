import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { t } from '@/lib/i18n';
import type { BreadcrumbItem } from '@/types';

/** Where this page is, with links back to the pages above it. */
export function Breadcrumbs({ items }: { items: BreadcrumbItem[] }) {
    if (items.length === 0) {
        return null;
    }

    return (
        <nav aria-label={t('common.breadcrumb')} className="min-w-0 py-1">
            <ol className="flex flex-wrap items-center gap-x-2 text-sm text-muted-foreground">
                {items.map((item, index) => (
                    <li key={index} className="flex min-w-0 items-center gap-2">
                        {index > 0 && (
                            <ChevronRight
                                aria-hidden
                                className="size-3.5 shrink-0"
                            />
                        )}
                        {index < items.length - 1 ? (
                            <Link
                                href={item.href}
                                className="hover:text-foreground"
                            >
                                {item.title}
                            </Link>
                        ) : (
                            <span
                                aria-current="page"
                                className="min-w-0 break-words text-foreground"
                            >
                                {item.title}
                            </span>
                        )}
                    </li>
                ))}
            </ol>
        </nav>
    );
}
