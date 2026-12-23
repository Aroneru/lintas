import type { ComponentProps, MouseEvent } from 'react';
import type { Selection } from '@/map/types';
import { map } from '@/routes';

export const placeUrl = (campus: string, place: Selection | null): string =>
    map.url(campus, {
        query: place ? { [place.type]: place.id } : {},
    });

/**
 * A link to a place on the map. It has a real address, so it can be copied or
 * opened in a new tab, but a normal click doesn't need the server.
 */
export function PlaceLink({
    campus,
    place,
    onSelect,
    ...props
}: Omit<ComponentProps<'a'>, 'href' | 'onClick' | 'onSelect'> & {
    campus: string;
    place: Selection;
    onSelect: (place: Selection) => void;
}) {
    const follow = (event: MouseEvent) => {
        const newTab =
            event.metaKey || event.ctrlKey || event.shiftKey || event.altKey;

        if (!newTab) {
            event.preventDefault();
            onSelect(place);
        }
    };

    return (
        <a
            id={`${place.type}-${place.id}`}
            href={placeUrl(campus, place)}
            onClick={follow}
            {...props}
        />
    );
}
