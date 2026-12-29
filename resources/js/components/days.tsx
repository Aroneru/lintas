import { CheckboxGroup } from '@/components/field';
import { t } from '@/lib/i18n';
import type { MessageKey } from '@/lib/i18n';

/** From 1 for Monday to 7 for Sunday, with their names. */
const days = () =>
    [1, 2, 3, 4, 5, 6, 7].map((day) => ({
        value: String(day),
        label: t(`day.${day}` as MessageKey),
    }));

/** For a select with one day of the week. */
export function DayOptions() {
    return days().map(({ value, label }) => (
        <option key={value} value={value}>
            {label}
        </option>
    ));
}

/** Any days of the week, or none. */
export function DayCheckboxes({
    selected,
    ...props
}: {
    label: string;
    name: string;
    selected: number[];
    error?: string;
}) {
    return (
        <CheckboxGroup
            {...props}
            options={days()}
            selected={selected.map(String)}
            // As many columns as fit, also for the longer English names.
            className="grid grid-cols-[repeat(auto-fill,minmax(6.25rem,1fr))] gap-x-2 sm:flex sm:flex-wrap sm:gap-x-6"
        />
    );
}
