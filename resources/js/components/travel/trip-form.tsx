import { Field } from '@/components/field';
import { SearchForm } from '@/components/search-form';
import { Button } from '@/components/ui/button';
import { Select } from '@/components/ui/select';
import { shortName } from '@/lib/campus';
import { t } from '@/lib/i18n';
import { index } from '@/routes/travel';
import { isDivided } from '@/travel/places';
import type { Campus } from '@/travel/types';

/** Asks for two places. The server answers with the page of that trip. */
export function TripForm({
    campuses,
    from,
    to,
}: {
    campuses: Campus[];
    /** Zones that are chosen already. */
    from?: number;
    to?: number;
}) {
    return (
        <SearchForm
            action={index.url()}
            className="flex flex-wrap items-end gap-3"
        >
            <PlaceField
                label={t('travel.from')}
                name="from"
                campuses={campuses}
                chosen={from}
            />
            <PlaceField
                label={t('travel.to')}
                name="to"
                campuses={campuses}
                chosen={to}
            />
            <Button type="submit" variant="secondary">
                {t('travel.show')}
            </Button>
        </SearchForm>
    );
}

function PlaceField({
    label,
    name,
    campuses,
    chosen,
}: {
    label: string;
    name: string;
    campuses: Campus[];
    chosen?: number;
}) {
    return (
        <Field label={label} className="w-full sm:w-72">
            {(control) => (
                <Select
                    {...control}
                    name={name}
                    defaultValue={chosen ?? ''}
                    required
                >
                    <option value="" disabled>
                        {t('travel.choose_place')}
                    </option>
                    {campuses.map((campus) =>
                        !isDivided(campus) ? (
                            <option
                                key={campus.name}
                                value={campus.zones[0].id}
                            >
                                {shortName(campus.name)}
                            </option>
                        ) : (
                            <optgroup
                                key={campus.name}
                                label={shortName(campus.name)}
                            >
                                {campus.zones.map(
                                    ({ id, code, name: full }) => (
                                        <option key={id} value={id}>
                                            {code ? `${code}, ${full}` : full}
                                        </option>
                                    ),
                                )}
                            </optgroup>
                        ),
                    )}
                </Select>
            )}
        </Field>
    );
}
