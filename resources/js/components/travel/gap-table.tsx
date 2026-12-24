import { router } from '@inertiajs/react';
import { ArrowDown, ArrowRight } from 'lucide-react';
import { useState } from 'react';
import type { FocusEvent, KeyboardEvent, MouseEvent } from 'react';
import { shortName } from '@/lib/campus';
import { t, tn } from '@/lib/i18n';
import { show } from '@/routes/travel';
import { level } from '@/travel/level';
import { isDivided, placeName, placesOf } from '@/travel/places';
import type { Place } from '@/travel/places';
import type { Campus, Cell } from '@/travel/types';
import '../../../css/travel.css';

/**
 * The minutes between all places, like the table of distances in a road atlas.
 *
 * There are hundreds of links in it. So the table is one stop for the Tab key,
 * arrow keys go from one to the next, and it listens to clicks itself instead
 * of making every link do so, which would hold up slow phones.
 */
export function GapTable({
    campuses,
    cells,
    labelledBy,
    describedBy,
}: {
    campuses: Campus[];
    cells: Cell[][];
    labelledBy: string;
    describedBy: string;
}) {
    const places = placesOf(campuses);
    const width = places.length;
    /** Which link the Tab key goes to, counted from the first in the table. */
    const [stop, setStop] = useState(0);
    const [column, setColumn] = useState<number | null>(null);

    const focus = (event: FocusEvent<HTMLTableElement>) => {
        const index = linksIn(event.currentTarget).indexOf(
            event.target as HTMLElement,
        );

        if (index >= 0) {
            setStop(index);
            setColumn(index % width);
        }
    };

    const move = (event: KeyboardEvent<HTMLTableElement>) => {
        const links = linksIn(event.currentTarget);
        const next = target(
            event,
            links.indexOf(event.target as HTMLElement),
            width,
        );

        // At the edge, the browser scrolls as usual.
        if (next !== null) {
            event.preventDefault();
            links[next].focus();
        }
    };

    const heading = (index: number, rows = 1) => (
        <th
            key={places[index].id}
            scope="col"
            rowSpan={rows}
            data-current={index === column || undefined}
        >
            <span>{placeName(places[index])}</span>
        </th>
    );
    const groups = campuses.map((campus, index) => ({
        name: shortName(campus.name),
        divided: isDivided(campus),
        zones: campus.zones,
        first: placesOf(campuses.slice(0, index)).length,
    }));

    return (
        <div className="gap-table">
            <table
                role="grid"
                aria-labelledby={labelledBy}
                aria-describedby={describedBy}
                onClick={open}
                onFocus={focus}
                onBlur={() => setColumn(null)}
                onKeyDown={move}
                onPointerOver={({ target: element }) => {
                    const cell = (element as Element).closest('td');
                    setColumn(cell && cell.cellIndex - 1);
                }}
                onPointerLeave={() => setColumn(null)}
            >
                <thead>
                    <tr>
                        <td rowSpan={2}>
                            <span>
                                {t('travel.to')}
                                <ArrowRight aria-hidden className="size-3.5" />
                            </span>
                            <span>
                                {t('travel.from')}
                                <ArrowDown aria-hidden className="size-3.5" />
                            </span>
                        </td>
                        {groups.map(({ name, divided, zones, first }) =>
                            divided ? (
                                <th
                                    key={name}
                                    scope="colgroup"
                                    colSpan={zones.length}
                                >
                                    <span>{name}</span>
                                </th>
                            ) : (
                                heading(first, 2)
                            ),
                        )}
                    </tr>
                    <tr>
                        {groups
                            .filter(({ divided }) => divided)
                            .map(({ zones, first }) =>
                                zones.map((_, index) => heading(first + index)),
                            )}
                    </tr>
                </thead>
                {groups.map(({ name, divided, zones, first }) => (
                    <tbody key={name}>
                        {divided && (
                            <tr>
                                <th scope="rowgroup" colSpan={width + 1}>
                                    <span>{name}</span>
                                </th>
                            </tr>
                        )}
                        {zones.map(({ id }, index) => (
                            <Row
                                key={id}
                                from={places[first + index]}
                                places={places}
                                cells={cells[first + index]}
                                stop={
                                    Math.floor(stop / width) === first + index
                                        ? stop % width
                                        : null
                                }
                            />
                        ))}
                    </tbody>
                ))}
            </table>
        </div>
    );
}

/** Its own component, so a change in one row doesn't touch the others. */
function Row({
    from,
    places,
    cells,
    stop,
}: {
    from: Place;
    places: Place[];
    cells: Cell[];
    stop: number | null;
}) {
    return (
        <tr>
            <th scope="row">{placeName(from)}</th>
            {cells.map((cell, index) => (
                <td key={places[index].id}>
                    <a
                        href={show.url([from.id, places[index].id])}
                        tabIndex={index === stop ? 0 : -1}
                        aria-label={inWords(cell)}
                        className="gap-cell"
                        data-level={cell ? level(cell[0]) : undefined}
                        data-origin={cell?.[2] ?? 'missing'}
                    >
                        {cell?.[0] ?? '?'}
                    </a>
                </td>
            ))}
        </tr>
    );
}

/** Such as "56 menit, naik ojol, diukur". */
function inWords(cell: Cell): string {
    if (cell === null) {
        return t('travel.missing');
    }

    const [minutes, mode, origin] = cell;

    return [
        tn('travel.count_minutes', minutes),
        t(mode === 'walk' ? 'travel.by_walk' : 'travel.by_ojol'),
        t(`travel.origin_${origin}`),
    ].join(', ');
}

const linksIn = (table: HTMLTableElement): HTMLElement[] => [
    ...table.querySelectorAll<HTMLElement>('td > a'),
];

/** Opens a link without loading a new document, unless someone wants a new tab. */
function open(event: MouseEvent<HTMLTableElement>): void {
    const link = (event.target as Element).closest('a');
    const { button, altKey, ctrlKey, metaKey, shiftKey } = event;

    if (link && button === 0 && !(altKey || ctrlKey || metaKey || shiftKey)) {
        event.preventDefault();
        router.visit(link.href);
    }
}

/** Where a key leads to, or null when it isn't one of ours. */
function target(
    { key, altKey, ctrlKey, metaKey, shiftKey }: KeyboardEvent,
    current: number,
    width: number,
): number | null {
    if (current < 0 || altKey || metaKey || shiftKey) {
        return null;
    }

    const row = Math.floor(current / width);
    const column = current % width;
    const last = width - 1;

    if (key === 'Home') {
        return ctrlKey ? 0 : row * width;
    }
    if (key === 'End') {
        return ctrlKey ? width * width - 1 : row * width + last;
    }
    if (ctrlKey) {
        return null;
    }

    switch (key) {
        case 'ArrowUp':
            return row > 0 ? current - width : null;
        case 'ArrowDown':
            return row < last ? current + width : null;
        case 'ArrowLeft':
            return column > 0 ? current - 1 : null;
        case 'ArrowRight':
            return column < last ? current + 1 : null;
        default:
            return null;
    }
}
