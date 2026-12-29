import { Field } from '@/components/field';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';

/** From when until when, in a row of a list. See Rows. */
export function TimeRange({
    time,
    field,
    autoFocus = false,
}: {
    /** Undefined for a new row. */
    time: { from: string; until: string } | undefined;
    field: (key: string) => { name: string; error: string | undefined };
    autoFocus?: boolean;
}) {
    return (
        <div className="flex gap-3">
            {(['from', 'until'] as const).map((end) => (
                <Field
                    key={end}
                    label={t(`common.${end}`)}
                    error={field(end).error}
                    className="w-28 sm:w-32"
                >
                    {(control) => (
                        <Input
                            {...control}
                            type="time"
                            name={field(end).name}
                            defaultValue={time?.[end]}
                            required
                            autoFocus={autoFocus && end === 'from'}
                        />
                    )}
                </Field>
            ))}
        </div>
    );
}
