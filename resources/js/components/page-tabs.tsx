import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { useCurrentUrl } from '@/hooks/use-current-url';

/** Pages about the same thing. Each of them has an address of its own. */
export function PageTabs({
    label,
    tabs,
}: {
    /** For screen readers. */
    label: string;
    tabs: {
        title: string;
        href: NonNullable<InertiaLinkProps['href']>;
        icon: LucideIcon;
    }[];
}) {
    const { isCurrentUrl } = useCurrentUrl();

    return (
        <nav aria-label={label} className="flex gap-1 border-b">
            {tabs.map(({ title, href, icon: Icon }) => (
                <Link
                    key={title}
                    href={href}
                    prefetch
                    aria-current={isCurrentUrl(href) ? 'page' : undefined}
                    className="-mb-px flex min-h-10 items-center gap-2 border-b-3 border-transparent px-3 text-sm -outline-offset-2 hover:border-input aria-[current=page]:border-primary aria-[current=page]:font-semibold pointer-coarse:min-h-11"
                >
                    <Icon aria-hidden className="size-4 shrink-0" />
                    {title}
                </Link>
            ))}
        </nav>
    );
}
