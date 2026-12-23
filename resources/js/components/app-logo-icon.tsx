import type { SVGAttributes } from 'react';

/** An L drawn as a route between two stops. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg viewBox="0 0 32 32" fill="none" aria-hidden="true" {...props}>
            <path
                d="M9 8v11a5 5 0 0 0 5 5h9"
                stroke="currentColor"
                strokeWidth="4"
                strokeLinecap="round"
            />
            <circle
                cx="9"
                cy="7"
                r="3.5"
                fill="var(--plate)"
                stroke="currentColor"
                strokeWidth="2.5"
            />
            <circle
                cx="25"
                cy="24"
                r="3.5"
                fill="var(--plate)"
                stroke="currentColor"
                strokeWidth="2.5"
            />
        </svg>
    );
}
