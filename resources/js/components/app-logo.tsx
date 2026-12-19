import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';

export default function AppLogo({ nameClassName }: { nameClassName?: string }) {
    return (
        <>
            <AppLogoIcon className="size-8 shrink-0 text-primary" />
            <span className={cn('text-lg font-semibold', nameClassName)}>
                Lintas
            </span>
        </>
    );
}
