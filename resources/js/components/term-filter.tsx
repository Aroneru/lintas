import { Field } from '@/components/field';
import { Select } from '@/components/ui/select';
import { t } from '@/lib/i18n';

export type TermChoice = { id: number; name: string };

/** For lists that are different in each semester. */
export function TermFilter({
    terms,
    chosen,
}: {
    terms: TermChoice[];
    chosen: number;
}) {
    return (
        <Field label={t('schedules.term')} className="min-w-48">
            {(control) => (
                <Select {...control} name="term" defaultValue={chosen}>
                    {terms.map(({ id, name }) => (
                        <option key={id} value={id}>
                            {name}
                        </option>
                    ))}
                </Select>
            )}
        </Field>
    );
}
