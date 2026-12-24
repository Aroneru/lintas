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
import id from '@lang/id.json';
import { setMessages } from '@/lib/i18n';
import { RouteMap } from '@/map/route-map';
import { pretendToDraw } from '@/test/canvas';
import type { RouteStep } from '@/travel/types';

/** A few hundred metres south of the equator, going east. */
const walk: RouteStep = {
    by: 'walk',
    to: 'Gerbang <b>Utara</b>',
    metres: 30,
    line: 'f_gg@sr{jSVk@?A',
};
const ride: RouteStep = {
    by: 'ride',
    to: 'Jalan Contoh',
    metres: 12_000,
    line: '~_gg@at{jSvY}rAja@ocC',
};
const walkOn: RouteStep = {
    by: 'walk',
    to: null,
    metres: 30,
    line: 'b}hg@olbkSNm@',
};

const tiles = {
    url: 'https://tiles.example.test/{z}/{x}/{y}.png',
    attribution: '© Penyedia Contoh',
    max_zoom: 19,
};

let element: HTMLElement;
const onTilesFailed = vi.fn();

const open = (steps: RouteStep[] = [walk, ride, walkOn]): RouteMap => {
    const map = new RouteMap(element, { tiles, onTilesFailed });
    map.show(steps, { from: 'FEM', to: 'Cilibende' });

    return map;
};

const leaflet = (map: RouteMap): L.Map => (map as never as { map: L.Map }).map;

/** What is drawn on top of the wide lines that keep a route apart from streets. */
const lines = (): string[] =>
    [...element.querySelectorAll('path[class*="route-by"]')].map(
        (line) => /route-by-(\w+)/.exec(line.getAttribute('class')!)![1],
    );

const labels = (): (string | null)[] =>
    [...element.querySelectorAll('.map-label')].map(
        ({ textContent }) => textContent,
    );

/** Someone who asked for less movement, so the map moves at once. */
const pretendScreen = (kind: 'touch' | 'mouse') =>
    vi.spyOn(globalThis, 'matchMedia').mockImplementation(
        (query) =>
            ({
                matches: query.includes('coarse')
                    ? kind === 'touch'
                    : query.includes('reduced-motion'),
            }) as MediaQueryList,
    );

beforeAll(() => {
    pretendToDraw();
    setMessages('id', id);
});

beforeEach(() => {
    document.body.replaceChildren();
    element = document.body.appendChild(document.createElement('div'));
    onTilesFailed.mockReset();
    pretendScreen('mouse');
});

afterEach(() => {
    vi.restoreAllMocks();
});

describe('RouteMap', () => {
    it('draws a walk and a ride as different lines', () => {
        open();

        expect(lines()).toEqual(['walk', 'ride', 'walk']);
    });

    it('names where the trip starts and ends, and where people change', () => {
        open();

        expect(labels()).toEqual([
            'Gerbang <b>Utara</b>',
            'Jalan Contoh',
            'FEM',
            'Cilibende',
        ]);
        // People type names, so they must never be read as HTML.
        expect(element.querySelector('.map-label b')).toBeNull();
    });

    it('shows another route instead of the one before', () => {
        const map = open();

        map.show([{ ...walk, to: null }], { from: 'FEM', to: 'CCR' });

        expect(lines()).toEqual(['walk']);
        expect(labels()).toEqual(['FEM', 'CCR']);
    });

    it('has the whole route in sight, and moves to one step or back', () => {
        const map = open();
        const whole = leaflet(map).getBounds();
        expect(whole.contains([-6.5946, 106.80634])).toBe(true);
        expect(whole.contains([-6.60458, 106.84143])).toBe(true);

        const scroll = vi.fn();
        element.scrollIntoView = scroll;
        map.showStep(0);
        expect(scroll).toHaveBeenCalledOnce();
        const near = leaflet(map).getBounds();
        expect(near.contains([-6.59472, 106.80657])).toBe(true);
        expect(near.contains([-6.60458, 106.84143])).toBe(false);

        map.showAll();
        expect(leaflet(map).getZoom()).toBe(
            leaflet(map).getBoundsZoom(whole, true),
        );
        expect(leaflet(map).getBounds().contains([-6.60458, 106.84143])).toBe(
            true,
        );
    });

    it('leaves the wheel to the page, until someone chose the map', () => {
        const map = leaflet(open());
        expect(map.scrollWheelZoom.enabled()).toBe(false);

        element.focus();
        expect(map.scrollWheelZoom.enabled()).toBe(true);

        element.blur();
        expect(map.scrollWheelZoom.enabled()).toBe(false);
    });

    it('leaves one finger to the page, but follows a mouse', () => {
        const map = open();
        expect(leaflet(map).dragging.enabled()).toBe(true);
        map.remove();

        pretendScreen('touch');
        expect(leaflet(open()).dragging.enabled()).toBe(false);
    });

    it('always names OpenStreetMap, where the roads come from', () => {
        open();

        expect(
            element.querySelector(
                '.leaflet-control-attribution [href="https://www.openstreetmap.org/copyright"]',
            ),
        ).toHaveTextContent('Rute: kontributor OpenStreetMap');
    });

    it('says when the background fails, and keeps the route', () => {
        open();

        element
            .querySelectorAll('.leaflet-tile-pane img')
            .forEach((image) => image.dispatchEvent(new Event('error')));

        expect(onTilesFailed).toHaveBeenLastCalledWith(true);
        expect(lines()).toHaveLength(3);
    });

    it('leaves nothing behind', () => {
        open().remove();

        expect(element.childElementCount).toBe(0);
    });
});
