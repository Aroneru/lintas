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
            {/* All in one flow, so a long name wraps like any other text. */}
            <ol className="text-sm break-words text-muted-foreground">
                {items.map((item, index) => (
                    <li key={index} className="inline">
                        {index > 0 && (
                            <ChevronRight
                                aria-hidden
                                className="mx-2 inline size-3.5 align-[-0.125em]"
                            />
                        )}
                        {index < items.length - 1 ? (
                            <Link
                                href={item.href}
                                className="underline underline-offset-4 hover:text-foreground"
                            >
                                {item.title}
                            </Link>
                        ) : (
                            <span
                                aria-current="page"
                                className="text-foreground"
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
