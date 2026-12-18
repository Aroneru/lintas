import type { User } from '@/types';

/** The first letters of the first and last name. */
function initials(name: string): string {
    const words = name.trim().split(/\s+/);

    return [words.at(0), words.length > 1 ? words.at(-1) : '']
        .map((word) => word?.charAt(0) ?? '')
        .join('')
        .toUpperCase();
}

export function UserInfo({
    user,
    showEmail = false,
}: {
    user: User;
    showEmail?: boolean;
}) {
    return (
        <>
            <span
                aria-hidden
                className="flex size-8 shrink-0 items-center justify-center rounded-full bg-secondary text-xs font-semibold text-secondary-foreground"
            >
                {initials(user.name)}
            </span>
            <span className="grid flex-1 text-left text-sm leading-tight">
                <span className="truncate font-medium">{user.name}</span>
                {showEmail && (
                    <span className="truncate text-xs text-muted-foreground">
                        {user.email}
                    </span>
                )}
            </span>
        </>
    );
}
