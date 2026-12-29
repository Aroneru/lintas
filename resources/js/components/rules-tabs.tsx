import { CalendarRange, ListChecks } from 'lucide-react';
import { PageTabs } from '@/components/page-tabs';
import { t } from '@/lib/i18n';
import { edit as rules } from '@/routes/rules';
import { index as terms } from '@/routes/terms';

/** The two pages behind "Aturan" in the menu. */
export function RulesTabs() {
    return (
        <PageTabs
            label={t('rules.parts')}
            tabs={[
                {
                    title: t('rules.of_schedules'),
                    href: rules(),
                    icon: ListChecks,
                },
                {
                    title: t('terms.title'),
                    href: terms(),
                    icon: CalendarRange,
                },
            ]}
        />
    );
}
