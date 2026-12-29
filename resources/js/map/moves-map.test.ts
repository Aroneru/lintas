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
import { MovesMap } from '@/map/moves-map';
import type { MoveLine, MovePlace } from '@/schedules/types';
import { pretendToDraw } from '@/test/canvas';

const place = (name: string, ...at: [number, number]): MovePlace => ({
    name: `IPB ${name}`,
    short: name,
    at,
});

const dramaga = place('Dramaga', -6.55527, 106.72502);
const cilibende = place('Cilibende', -6.58993, 106.80702);
const gunungGede = place('Gunung Gede', -6.58743, 106.80725);
const baranangsiang = place('Baranangsiang', -6.60111, 106.80686);
const sukabumi = place('Sukabumi', -6.94152, 106.95453);

const line = (
    key: string,
    between: MoveLine['between'],
    [broken, tight, unknown]: [number, number, number],
): MoveLine => ({
    key,
    between,
    levels: { broken, tight, unknown },
    shortfall: null,
    far: between[1] === sukabumi,
});

const toCity = line('c1-c4', [dramaga, cilibende], [3, 1, 0]);
const inCity = line('c4-c5', [cilibende, baranangsiang], [0, 1, 1]);
const farAway = line('c1-c6', [dramaga, sukabumi], [2, 0, 0]);

const tiles = {
    url: 'https://tiles.example.test/{z}/{x}/{y}.png',
    attribution: '© Penyedia Contoh',
    max_zoom: 19,
};

let element: HTMLElement;
const onChoose = vi.fn();

const open = (...lines: MoveLine[]): MovesMap => {
    const map = new MovesMap(element, { tiles, onTilesFailed: vi.fn() });
    map.show(lines, onChoose);

    return map;
};

const leaflet = (map: MovesMap): L.Map => (map as never as { map: L.Map }).map;

/** The line of this pair as people see it, without what lies around it. */
const drawn = (): Element[] => [...element.querySelectorAll('path.move-line')];

const texts = (selector: string): (string | null)[] =>
    [...element.querySelectorAll(selector)].map(
        ({ textContent }) => textContent,
    );

/** jsdom gives everything a size of zero. */
const pretendSize = (width: number, height: number) => {
    vi.spyOn(HTMLElement.prototype, 'offsetWidth', 'get').mockReturnValue(
        width,
    );
    vi.spyOn(HTMLElement.prototype, 'offsetHeight', 'get').mockReturnValue(
        height,
    );
};

beforeAll(() => {
    pretendToDraw();
    setMessages('id', id);
});

beforeEach(() => {
    document.body.replaceChildren();
    element = document.body.appendChild(document.createElement('div'));
    onChoose.mockReset();
    // Someone with a mouse who asked for less movement, so it moves at once.
    vi.spyOn(globalThis, 'matchMedia').mockImplementation(
        (query) =>
            ({ matches: query.includes('reduced-motion') }) as MediaQueryList,
    );
});

afterEach(() => {
    vi.restoreAllMocks();
});

describe('MovesMap', () => {
    it('draws a line in the look of its worst move', () => {
        open(
            toCity,
            inCity,
            line('c3-c5', [gunungGede, baranangsiang], [0, 0, 2]),
        );

        const looks = drawn().map(
            (path) =>
                /move-(broken|tight|unknown)/.exec(path.classList.value)![1],
        );
        expect(looks.toSorted()).toEqual(['broken', 'tight', 'unknown']);
    });

    it('draws a wider line where more moves do not work', () => {
        open(toCity, line('c4-c5', [cilibende, baranangsiang], [1, 0, 0]));

        const [one, four] = drawn()
            .map((path) => Number(path.getAttribute('stroke-width')))
            .toSorted((a, b) => a - b);
        expect(four).toBeGreaterThan(one);
    });

    it('has the number of each line, and the name of each place once', () => {
        open(toCity, inCity);

        expect(texts('.move-count')).toEqual(['4', '2']);
        expect(texts('.plate')).toEqual([
            'Dramaga',
            'Cilibende',
            'Baranangsiang',
        ]);
    });

    it('never reads a name as HTML', () => {
        open(
            line('c1-c4', [dramaga, place('<b>X</b>', -6.6, 106.8)], [1, 0, 0]),
        );

        expect(texts('.plate')).toContain('<b>X</b>');
        expect(element.querySelector('.plate b')).toBeNull();
    });

    it('draws a ring for two rooms in one zone', () => {
        open(line('z20-z20', [cilibende, cilibende], [1, 0, 0]));

        const [ring] = drawn();
        // Leaflet draws a circle as two arcs, and a line as many short parts.
        expect(ring.getAttribute('d')).toMatch(/a/);
        expect(texts('.move-count')).toEqual(['1']);
        expect(texts('.plate')).toEqual(['Cilibende']);
    });

    it('starts with everything in sight, except what is far away', () => {
        const bounds = leaflet(open(toCity, inCity, farAway)).getBounds();

        for (const { at } of [dramaga, cilibende, baranangsiang]) {
            expect(bounds.contains(at)).toBe(true);
        }
        expect(bounds.contains(sukabumi.at)).toBe(false);
    });

    it('starts far away when there is nothing else', () => {
        const bounds = leaflet(open(farAway)).getBounds();

        expect(bounds.contains(dramaga.at)).toBe(true);
        expect(bounds.contains(sukabumi.at)).toBe(true);
    });

    it('says which line someone clicked, on the line or on its number', () => {
        open(toCity, inCity);
        const click = () => new MouseEvent('click', { bubbles: true });

        // The worst line comes last, on top of the others.
        element.querySelectorAll('path.move-hit')[1].dispatchEvent(click());
        element.querySelectorAll('.move-count')[1].dispatchEvent(click());

        expect(onChoose.mock.calls.flat()).toHaveLength(2);
        expect(onChoose).toHaveBeenCalledWith('c1-c4');
        expect(onChoose).toHaveBeenCalledWith('c4-c5');
    });

    it('moves to a chosen line and marks it, until none is chosen', () => {
        const map = open(toCity, inCity);
        const before = leaflet(map).getZoom();

        map.choose('c4-c5');
        expect(leaflet(map).getZoom()).toBeGreaterThan(before);
        expect(leaflet(map).getBounds().contains(cilibende.at)).toBe(true);
        expect(leaflet(map).getBounds().contains(baranangsiang.at)).toBe(true);
        expect(
            element.querySelector('path.move-line.move-chosen')!.classList,
        ).toContain('move-tight');
        expect(texts('.move-chosen .move-count')).toEqual(['2']);
        // In front of the other lines, but never on top of its own places.
        const looks = [...element.querySelectorAll('path')].map(
            ({ classList }) => classList[0],
        );
        expect(looks.slice(-6)).toEqual([
            'move-casing',
            'move-line',
            'move-hit',
            'move-place',
            'move-place',
            'move-place',
        ]);

        map.choose(null);
        expect(leaflet(map).getZoom()).toBe(before);
        expect(element.querySelector('.move-chosen')).toBeNull();
    });

    it('measures all labels at once', () => {
        // After a change, the first question about a size makes a phone work
        // out the whole page again.
        const there = new Set<number>();
        vi.spyOn(
            HTMLElement.prototype,
            'offsetWidth',
            'get',
        ).mockImplementation(() => {
            there.add(element.querySelectorAll('.map-label').length);

            return 20;
        });

        open(toCity, inCity);

        // Leaflet asks once before that. Then three names and two numbers.
        expect([...there]).toEqual([0, 5]);
    });

    it('leaves out what has no room, until someone comes closer', () => {
        pretendSize(110, 22);
        const map = open(
            toCity,
            line('c3-c4', [gunungGede, cilibende], [1, 0, 0]),
            line('c3-c5', [gunungGede, baranangsiang], [1, 0, 0]),
            inCity,
        );
        const far = texts('.map-label').length;
        // Four names and four numbers.
        expect(far).toBeLessThan(8);
        expect(far).toBeGreaterThan(2);

        leaflet(map).setView(cilibende.at, 16, { animate: false });
        expect(texts('.map-label')).toHaveLength(8);
    });

    it('draws new lines in place of the ones before', () => {
        const map = open(toCity, inCity);

        map.show([toCity], onChoose);

        expect(drawn()).toHaveLength(1);
        expect(texts('.plate')).toEqual(['Dramaga', 'Cilibende']);
    });

    it('keeps what people look at when the same comes again', () => {
        const map = open(toCity, inCity);
        map.choose('c4-c5');
        leaflet(map).setView(dramaga.at, 17, { animate: false });

        // As after a visit that asks the server for the same page.
        map.show([{ ...toCity }, { ...inCity }], onChoose);
        map.choose('c4-c5');

        expect(leaflet(map).getZoom()).toBe(17);
        expect(leaflet(map).getBounds().contains(dramaga.at)).toBe(true);
        expect(element.querySelectorAll('.move-line.move-chosen')).toHaveLength(
            1,
        );
    });

    it('leaves nothing behind', () => {
        open(toCity).remove();

        expect(element.childElementCount).toBe(0);
    });
});
