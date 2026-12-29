import { Download } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';

/** How it works, for someone without a file. */
export function Steps({
    template,
    fill,
    children,
}: {
    /** Where the template is, for each kind of file. */
    template: (format: 'xlsx' | 'csv') => string;
    /** How to fill it in. */
    fill: string;
    /** The form for the file. */
    children: ReactNode;
}) {
    return (
        <ol className="max-w-prose space-y-6 [counter-reset:step]">
            <Step>
                <p className="font-medium">{t('import.step_template')}</p>
                <div className="flex flex-wrap gap-2">
                    {(['xlsx', 'csv'] as const).map((format) => (
                        <Button key={format} variant="outline" asChild>
                            <a href={template(format)} download>
                                <Download aria-hidden />
                                {t(`import.template_${format}`)}
                            </a>
                        </Button>
                    ))}
                </div>
            </Step>
            <Step>
                <p>{fill}</p>
            </Step>
            <Step>
                <p className="font-medium">{t('import.step_upload')}</p>
                {children}
            </Step>
        </ol>
    );
}

function Step({ children }: { children: ReactNode }) {
    return (
        <li className="relative space-y-3 pl-11 [counter-increment:step] before:absolute before:top-0 before:left-0 before:flex before:size-7 before:items-center before:justify-center before:rounded-full before:border-[3px] before:border-primary before:text-sm before:font-semibold before:tabular-nums before:content-[counter(step)] not-last:after:absolute not-last:after:top-8 not-last:after:-bottom-5 not-last:after:left-[0.8125rem] not-last:after:w-[3px] not-last:after:bg-primary/35">
            {children}
        </li>
    );
}
