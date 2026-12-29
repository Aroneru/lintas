import L from 'leaflet';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { CampusMap } from '@/map/campus-map';
import { outlineOf } from '@/map/outline';
import type { Building, Campus, Places, Shape, Zone } from '@/map/types';
import { pretendToDraw } from '@/test/canvas';

const square = (west: number, south: number, size = 0.001): Shape => ({
    type: 'Polygon',
    coordinates: [
        [
            [west, south],
            [west + size, south],
            [west + size, south + size],
            [west, south + size],
            [west, south],
        ],
    ],
});

const campus = {
    code: 'contoh',
    shape: square(106.8, -6.6, 0.01),
} as Campus;

const places: Places = {
    zones: [
        {
            id: 1,
            code: 'A',
            name: 'Zona A',
            shape: JSON.stringify(square(106.801, -6.599, 0.004)),
            shape_source: 'osm',
        } as Zone,
    ],
    buildings: [
        {
            id: 2,
            name: '<img src=x onerror=alert(1)>',
            shape: JSON.stringify(square(106.802, -6.598)),
        } as Building,
        { id: 3, shape: JSON.stringify(square(106.807, -6.592)) } as Building,
    ],
    gates: [
        { id: 4, kind: 'gate', position: 'boundary', location: [106.8, -6.6] },
    ],
    rooms: { 2: 5 },
};

const tiles = {
    url: 'https://tiles.example.test/{z}/{x}/{y}.png',
    attribution: '© Penyedia Contoh',
    max_zoom: 19,
};

let element: HTMLElement;
const onSelect = vi.fn();
const onTilesFailed = vi.fn();

const open = (options = {}): CampusMap => {
    const map = new CampusMap(element, {
        tiles,
        onSelect,
        onTilesFailed,
        ...options,
    });
    map.showCampus(campus);
    map.showPlaces(places);

    return map;
};

/** The Leaflet map inside, to play the part of a mouse. */
const leaflet = (map: CampusMap): L.Map => (map as never as { map: L.Map }).map;

const shapesOn = (map: CampusMap): number => {
    let count = 0;
    leaflet(map).eachLayer((layer) => {
        count += layer instanceof L.Polygon ? 1 : 0;
    });

    return count;
};

/** Leaflet numbers every layer, a new one gets a new number. */
const shapeIds = (map: CampusMap): number[] => {
    const ids: number[] = [];
    leaflet(map).eachLayer((layer) => {
        if (layer instanceof L.Polygon) {
            ids.push(L.stamp(layer));
        }
    });

    return ids;
};

const clickOn = (map: CampusMap, title: string): void => {
    leaflet(map).eachLayer((layer) => {
        if ((layer.options as { title?: string }).title === title) {
            layer.fire('click', {
                originalEvent: new MouseEvent('click'),
                latlng: L.latLng(-6.6, 106.8),
            });
        }
    });
};

beforeAll(pretendToDraw);

beforeEach(() => {
    document.body.replaceChildren();
    element = document.body.appendChild(document.createElement('div'));
    onSelect.mockReset();
    onTilesFailed.mockReset();
});

describe('CampusMap', () => {
    it('always names OpenStreetMap, also with tiles from someone else', () => {
        open();
        const credit = element.querySelector('.leaflet-control-attribution');

        expect(credit).toHaveTextContent('Penyedia Contoh');
        expect(
            credit?.querySelector(
                '[href="https://www.openstreetmap.org/copyright"]',
            ),
        ).toBeInTheDocument();
    });

    it('names OpenStreetMap only once with its own tiles', () => {
        open({
            tiles: {
                ...tiles,
                attribution:
                    '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
            },
        });

        expect(
            element.querySelectorAll(
                '[href="https://www.openstreetmap.org/copyright"]',
            ),
        ).toHaveLength(1);
    });

    it('says when the background fails, and keeps the shapes', () => {
        const map = open();
        const before = shapesOn(map);
        const images = element.querySelectorAll('.leaflet-tile-pane img');
        expect(images.length).toBeGreaterThan(0);

        images.forEach((image) => image.dispatchEvent(new Event('error')));

        expect(onTilesFailed).toHaveBeenLastCalledWith(true);
        expect(shapesOn(map)).toBe(before);
        expect(before).toBe(4);
    });

    it('stays quiet when only some tiles are missing', () => {
        open();
        element
            .querySelectorAll('.leaflet-tile-pane img')
            .forEach((image, index) =>
                image.dispatchEvent(new Event(index === 0 ? 'load' : 'error')),
            );

        expect(onTilesFailed).toHaveBeenLastCalledWith(false);
    });

    it('tells which place was clicked, or that nothing was', () => {
        const map = open();

        clickOn(map, 'Zona A');
        expect(onSelect).toHaveBeenLastCalledWith({ type: 'zone', id: 1 });

        leaflet(map).fire('click', { latlng: L.latLng(0, 0) });
        expect(onSelect).toHaveBeenLastCalledWith(null);
    });

    it('moves to a place from the list, but not to one that was clicked', () => {
        const map = open();
        leaflet(map).setZoom(13, { animate: false });
        const move = vi.spyOn(leaflet(map), 'fitBounds');

        clickOn(map, 'Zona A');
        map.select({ type: 'zone', id: 1 });
        expect(move).not.toHaveBeenCalled();

        map.select({ type: 'building', id: 3 });
        expect(move).toHaveBeenCalledOnce();

        // The same place again, for example because the data was refreshed.
        map.select({ type: 'building', id: 3 });
        expect(move).toHaveBeenCalledOnce();
    });

    it('never reads a name as HTML', () => {
        const map = open();
        leaflet(map).eachLayer((layer) => {
            if (
                (layer.options as { title?: string }).title?.startsWith('<img')
            ) {
                layer.fire(
                    'mouseover',
                    { latlng: L.latLng(-6.598, 106.802) },
                    true,
                );
            }
        });

        const tooltip = element.querySelector('.leaflet-tooltip');
        expect(tooltip).toHaveTextContent('<img src=x onerror=alert(1)>');
        expect(tooltip?.querySelector('img')).toBeNull();
    });

    it('keeps its shapes when another class of the page changes', async () => {
        const map = open();
        const before = shapeIds(map);

        // Inertia's own loading bar did this, for example.
        document.documentElement.classList.add('nprogress-busy');
        await Promise.resolve();
        document.documentElement.classList.remove('nprogress-busy');
        await Promise.resolve();

        expect(shapeIds(map)).toEqual(before);
    });

    it('draws its shapes again in the colors of another theme', async () => {
        element.style.setProperty('--map-zone', 'rgb(0, 0, 255)');
        const map = open();
        const before = shapeIds(map);

        element.style.setProperty('--map-zone', 'rgb(255, 255, 0)');
        document.documentElement.classList.add('dark');
        await Promise.resolve();
        document.documentElement.classList.remove('dark');

        expect(shapeIds(map)).not.toEqual(before);
    });

    it('shows codes of zones on the map, and leaves out an undivided campus', () => {
        const map = open();
        expect(element.querySelector('.map-label')).toHaveTextContent('A');

        map.showPlaces({
            ...places,
            zones: [
                { ...places.zones[0], code: 'KAMPUS', shape_source: 'campus' },
            ],
        });
        expect(element.querySelector('.map-label')).toBeNull();
    });
});

describe('a campus with many buildings', () => {
    /** Buildings side by side, thirty in a row. */
    const crowded = (count: number): Places => ({
        zones: [],
        buildings: Array.from(
            { length: count },
            (_, index) =>
                ({
                    id: 100 + index,
                    shape: JSON.stringify(
                        square(
                            106.8 + (index % 30) * 0.0003,
                            -6.6 + Math.floor(index / 30) * 0.0003,
                            0.0002,
                        ),
                    ),
                }) as Building,
        ),
        gates: [],
        rooms: {},
    });

    /** Each look at the clock takes a millisecond, as on a slow phone. */
    const slowClock = () => {
        let now = 0;
        vi.spyOn(performance, 'now').mockImplementation(() => ++now);
    };

    const aMoment = () => new Promise((resolve) => setTimeout(resolve, 50));

    /** After what is waiting already, like the next part of a drawing. */
    const nextTask = () => new Promise((resolve) => setTimeout(resolve, 0));

    afterEach(() => {
        vi.restoreAllMocks();
    });

    it('draws them in parts, so that a phone still reacts to a tap', async () => {
        slowClock();
        const map = open();
        const outline = shapesOn(map) - 3;

        map.showPlaces(crowded(300));
        await nextTask();
        expect(shapesOn(map) - outline).toBeGreaterThan(0);
        expect(shapesOn(map) - outline).toBeLessThan(300);

        // How long that takes depends on what else the computer is doing.
        await vi.waitFor(() => expect(shapesOn(map) - outline).toBe(300), {
            timeout: 20_000,
        });
    }, 30_000);

    it('waits with the first part, as the page has just had a lot to do with them', async () => {
        slowClock();
        const map = open();
        const outline = shapesOn(map) - 3;

        map.showPlaces(crowded(300));
        expect(shapesOn(map) - outline).toBe(0);

        await nextTask();
        expect(shapesOn(map) - outline).toBeGreaterThan(0);
    });

    it('draws a few places at once', () => {
        const map = open();
        const outline = shapesOn(map) - 3;

        map.showPlaces(crowded(10));

        expect(shapesOn(map) - outline).toBe(10);
    });

    it('draws neighbours together, so each part redraws only a strip of the map', async () => {
        slowClock();
        const map = open();

        map.showPlaces(crowded(300));
        await nextTask();
        const drawn: number[] = [];
        leaflet(map).eachLayer((layer) => {
            const bounds = layer instanceof L.Polygon && layer.getBounds();
            if (bounds && bounds.getEast() - bounds.getWest() < 0.001) {
                drawn.push(bounds.getWest());
            }
        });

        // The buildings are listed row by row, thirty to a row.
        expect(drawn.length).toBeGreaterThan(10);
        expect(Math.max(...drawn) - Math.min(...drawn)).toBeLessThan(
            (30 * 0.0003) / 4,
        );
    });

    it('reads an outline when it draws it, not all of them at once', async () => {
        slowClock();
        const map = open();
        const read = vi.spyOn(JSON, 'parse');

        map.showPlaces(crowded(300));
        await nextTask();

        expect(read.mock.calls.length).toBeGreaterThan(0);
        expect(read.mock.calls.length).toBeLessThan(100);
    });

    it('keeps each part short, even on a very slow phone', async () => {
        let now = 0;
        vi.spyOn(performance, 'now').mockImplementation(() => (now += 10));
        const map = open();
        const outline = shapesOn(map) - 3;

        map.showPlaces(crowded(300));
        await nextTask();

        expect(shapesOn(map) - outline).toBeGreaterThan(0);
        expect(shapesOn(map) - outline).toBeLessThan(5);
    });

    it('stops drawing places that were replaced', async () => {
        slowClock();
        const map = open();
        const before = shapesOn(map);

        map.showPlaces(crowded(300));
        map.showPlaces(places);
        await aMoment();

        expect(shapesOn(map)).toBe(before);
    });

    it('stops drawing when the map is closed', async () => {
        slowClock();
        const map = open();
        const failed = vi.fn();
        window.addEventListener('error', failed);

        map.showPlaces(crowded(300));
        map.remove();
        await aMoment();

        window.removeEventListener('error', failed);
        expect(failed).not.toHaveBeenCalled();
    });

    it('draws nothing any more when the map closes right after a zoom', async () => {
        const failed = vi.fn((event: ErrorEvent) => event.preventDefault());
        window.addEventListener('error', failed);
        const map = open();
        await aMoment();

        // Marking a place asks for a drawing in the browser's next picture. The
        // end of a zoom draws at once, but that picture still comes.
        map.select({ type: 'zone', id: 1 });
        leaflet(map).setZoom(15, { animate: false });
        map.remove();
        await aMoment();

        window.removeEventListener('error', failed);
        expect(failed).not.toHaveBeenCalled();
    });

    it('can mark a place before its shape is drawn', () => {
        slowClock();
        const map = open();
        leaflet(map).setZoom(13, { animate: false });
        const move = vi.spyOn(leaflet(map), 'fitBounds');

        map.showPlaces(crowded(300));
        map.select({ type: 'building', id: 399 });

        expect(move).toHaveBeenCalledOnce();
    });
});

describe('editing an outline', () => {
    const handlers = () => ({
        onShape: vi.fn(),
        onDrawing: vi.fn(),
        onCrossing: vi.fn(),
        onFailed: vi.fn(),
    });

    const corners = () =>
        element.querySelectorAll<HTMLElement>(
            '.marker-icon:not(.marker-icon-middle)',
        );

    it('shows the points, and takes them away again without a change', async () => {
        const map = open();
        const before = shapesOn(map);
        const events = handlers();

        map.edit(outlineOf(places.buildings[1]), events);
        await vi.waitFor(() => expect(corners()).toHaveLength(4));
        expect(shapesOn(map)).toBe(before + 1);

        map.stopEditing();
        expect(corners()).toHaveLength(0);
        expect(shapesOn(map)).toBe(before);
        expect(events.onShape).not.toHaveBeenCalled();
    });

    it('selects nothing while someone is editing', async () => {
        const map = open();
        map.edit(outlineOf(places.buildings[1]), handlers());

        clickOn(map, 'Zona A');
        expect(onSelect).not.toHaveBeenCalled();

        map.stopEditing();
        clickOn(map, 'Zona A');
        expect(onSelect).toHaveBeenCalledOnce();
    });

    it('reports the outline after a point is removed', async () => {
        const map = open();
        const events = handlers();
        map.edit(outlineOf(places.buildings[1]), events);
        await vi.waitFor(() => expect(corners()).toHaveLength(4));

        corners()[0].dispatchEvent(
            new MouseEvent('contextmenu', { bubbles: true, cancelable: true }),
        );

        await vi.waitFor(() => expect(events.onShape).toHaveBeenCalled());
        const [shape] = events.onShape.mock.lastCall as [Shape];
        expect(shape.type).toBe('Polygon');
        expect(shape.coordinates[0]).toHaveLength(4);
    });

    it('shows an outline that was typed instead of drawn', async () => {
        const map = open();
        const editor = map.edit(null, handlers());
        await vi.waitFor(() =>
            expect(element).toHaveClass('geoman-draw-cursor'),
        );

        editor.replace(square(106.805, -6.595));
        expect(corners()).toHaveLength(4);
    });

    it('does nothing if the person already left when the tools arrive', async () => {
        const map = open();
        const events = handlers();
        map.edit(null, events);
        map.stopEditing();
        await import('@geoman-io/leaflet-geoman-free');
        await Promise.resolve();

        expect(events.onDrawing).not.toHaveBeenCalled();
    });
});
