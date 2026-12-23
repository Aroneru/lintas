import type { User } from '@/types';

/** The first letters of the first and last name. */
function initials(name: string): string {
    const words = name.trim().split(/\s+/);

    return [words.at(0), words.length > 1 ? words.at(-1) : '']
        .map((word) => word?.charAt(0) ?? '')
        .join('')
        .toUpperCase();
}

/** Initials in a circle, with the name next to it when there is room. */
export function UserInfo({ user }: { user: User }) {
    return (
        <>
            <span
                aria-hidden
                className="flex size-8 shrink-0 items-center justify-center rounded-full bg-secondary text-xs font-semibold text-secondary-foreground"
            >
                {initials(user.name)}
            </span>
            <span className="min-w-0 flex-1 truncate text-sm font-medium group-data-narrow/menu:sr-only">
                {user.name}
            </span>
        </>
    );
}
