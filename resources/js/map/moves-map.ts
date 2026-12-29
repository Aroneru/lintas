import L from 'leaflet';
import { t } from '@/lib/i18n';
import { arc, bends } from '@/map/arcs';
import type { Point } from '@/map/arcs';
import { arrange } from '@/map/arrange';
import { label, text } from '@/map/base-map';
import type { MapOptions } from '@/map/base-map';
import { PageMap } from '@/map/page-map';
import { countOf, lookOf, worstLevel } from '@/schedules/moves';
import type { MoveLine, MovePlace } from '@/schedules/types';
import '../../css/moves.css';

/** Curves are calculated at this zoom. They have the same form at any other. */
const ZOOM = 16;

/** In pixels. */
const DOT = 5;
const RING = 14;

/** Where the number of a line can be: in its middle, or further to one end. */
const ALONG = [12, 9, 15, 6, 18];

type Drawn = {
    line: MoveLine;
    /** Its curve on the ground, or one point for a ring. */
    way: L.LatLng[];
    /** From the lowest to the highest. */
    paths: L.Path[];
};

/** Something to read that moves aside for others. */
type Reading = {
    marker: L.Marker;
    width: number;
    height: number;
    /** Where it can be at the current zoom, the best spot first. */
    spots: () => Point[];
    /** The lines that it belongs to. */
    keys: string[];
};

/**
 * Moves that don't work, as a line for each two places. Lines are curves and
 * no roads: several roads share their first kilometres, so their lines would
 * cover each other.
 */
export class MovesMap extends PageMap {
    private lines = L.layerGroup();
    private dots = L.featureGroup();
    private readings = L.layerGroup();
    private drawn: Drawn[] = [];
    /** What matters more comes first, and gets the best spot. */
    private toRead: Reading[] = [];
    private chosen: string | null = null;
    /** What is drawn now, to compare it with what comes next. */
    private shown = '';

    constructor(element: HTMLElement, options: MapOptions) {
        super(element, options, t('moves.places_by'), {
            // Bogor and Sukabumi together, also on a phone.
            minZoom: 9,
        });
        this.lines.addTo(this.map);
        this.dots.addTo(this.map);
        this.readings.addTo(this.map);
        this.map.on('zoomend', () => this.arrange());
    }

    /**
     * Draws these lines in place of the ones before, the worst one first. If
     * they are still the same, people keep what they look at.
     */
    show(lines: MoveLine[], onChoose: (key: string) => void): void {
        const next = JSON.stringify(lines);

        if (next === this.shown) {
            return;
        }

        this.shown = next;
        this.lines.clearLayers();
        this.dots.clearLayers();
        this.readings.clearLayers();
        this.toRead = [];
        this.chosen = null;
        this.drawn = this.waysOf(lines).map((way, index) =>
            this.path(lines[index], way, onChoose),
        );

        // All of one kind before the next, so no line has a gap where the
        // space around another one crosses it. The worst lines are on top.
        for (const layer of [0, 1, 2]) {
            for (const { paths } of this.drawn.toReversed()) {
                paths[layer].addTo(this.lines);
            }
        }

        this.showAll(false);
        this.addReadings(onChoose);
        this.arrange();
    }

    /** Puts one line in front and moves to it. Without one, it shows all. */
    choose(key: string | null): void {
        if (key === this.chosen) {
            return;
        }

        const chosen = this.drawn.find(({ line }) => line.key === key);
        this.chosen = chosen?.line.key ?? null;
        chosen?.paths.forEach((path) => path.bringToFront());
        this.dots.bringToFront();

        if (chosen) {
            this.moveTo(L.latLngBounds(chosen.way), !this.still);
        } else {
            this.showAll();
        }

        this.arrange();
    }

    showAll(animate = !this.still): void {
        const near = this.drawn.filter(({ line }) => !line.far);
        const ways = (near.length > 0 ? near : this.drawn).flatMap(
            ({ way }) => way,
        );

        if (ways.length > 0) {
            this.moveTo(L.latLngBounds(ways), animate);
        }
    }

    private waysOf(lines: MoveLine[]): L.LatLng[][] {
        const ends = lines.map(({ between }): [Point, Point] => {
            const [from, to] = between.map(({ at }) =>
                this.map.project(at, ZOOM),
            );

            return [from, to];
        });

        return bends(ends).map((bend, index) =>
            isRing(lines[index])
                ? [L.latLng(lines[index].between[0].at)]
                : arc(ends[index], bend).map(({ x, y }) =>
                      this.map.unproject([x, y], ZOOM),
                  ),
        );
    }

    private path(
        line: MoveLine,
        way: L.LatLng[],
        onChoose: (key: string) => void,
    ): Drawn {
        const level = worstLevel(line);
        // Twice as many moves are two pixels more.
        const weight = Math.min(3 + 2 * Math.log2(countOf(line)), 11);
        const { dashes, cap } = lookOf(level, weight);
        const draw = (options: L.PathOptions): L.Path =>
            isRing(line)
                ? L.circleMarker(way[0], {
                      ...options,
                      radius: RING,
                      fill: false,
                  })
                : // Leaflet leaves out points, and then curves have corners.
                  L.polyline(way, { ...options, smoothFactor: 0 });

        return {
            line,
            way,
            paths: [
                draw({
                    className: 'move-casing',
                    weight: weight + 5,
                    interactive: false,
                }),
                draw({
                    className: `move-line move-${level}`,
                    weight,
                    dashArray: dashes,
                    lineCap: cap,
                    interactive: false,
                }),
                // Wide enough for a finger.
                draw({ className: 'move-hit', weight: 24 }).on('click', () =>
                    onChoose(line.key),
                ),
            ],
        };
    }

    /** Names of campuses matter most, then the numbers, then names of zones. */
    private addReadings(onChoose: (key: string) => void): void {
        const names = new Map<string, Reading>();

        for (const { line } of this.drawn) {
            for (const place of line.between) {
                const known = names.get(place.name);

                if (known) {
                    known.keys.push(line.key);
                } else {
                    L.circleMarker(place.at, {
                        className: 'move-place',
                        radius: DOT,
                        interactive: false,
                    }).addTo(this.dots);
                    names.set(place.name, this.name(place, line.key));
                }
            }
        }

        const isCampus = ({ keys }: Reading) =>
            keys.some((key) => key.startsWith('c'));
        const all = [...names.values()];

        this.toRead = [
            ...all.filter(isCampus),
            ...this.drawn.map((drawn) => this.count(drawn, onChoose)),
            ...all.filter((name) => !isCampus(name)),
        ];
    }

    private name({ short, at }: MovePlace, key: string): Reading {
        const size = this.add(label(short, at));
        const { width, height } = size;

        return {
            ...size,
            keys: [key],
            spots: () => {
                const { x, y } = this.map.latLngToLayerPoint(at);
                const up = height / 2 + DOT + 5;
                const aside = width / 2 + DOT + 5;

                return [
                    { x, y: y - up },
                    { x, y: y + up },
                    { x: x + aside, y },
                    { x: x - aside, y },
                    { x: x + aside - 8, y: y - up },
                    { x: x + aside - 8, y: y + up },
                    { x: x - aside + 8, y: y - up },
                    { x: x - aside + 8, y: y + up },
                ];
            },
        };
    }

    private count(
        { line, way }: Drawn,
        onChoose: (key: string) => void,
    ): Reading {
        const number = text(String(countOf(line)));
        number.className = `move-count move-${worstLevel(line)}`;

        const marker = L.marker(way[0], {
            icon: L.divIcon({
                className: 'map-label',
                iconSize: [24, 24],
                html: number,
            }),
            // The list next to the map has the same lines as links.
            keyboard: false,
        }).on('click', () => onChoose(line.key));

        return {
            ...this.add(marker),
            keys: [line.key],
            spots: () => {
                if (isRing(line)) {
                    const { x, y } = this.map.latLngToLayerPoint(way[0]);

                    return [
                        { x: x + RING, y: y - RING },
                        { x: x + RING, y: y + RING },
                        { x: x - RING, y: y - RING },
                        { x: x - RING, y: y + RING },
                    ];
                }

                return ALONG.map((part) =>
                    this.map.latLngToLayerPoint(way[part]),
                );
            },
        };
    }

    /** Puts something on the map, and measures it there. */
    private add(
        marker: L.Marker,
    ): Pick<Reading, 'marker' | 'width' | 'height'> {
        marker.addTo(this.readings);
        const element = marker.getElement()!.firstElementChild as HTMLElement;

        return {
            marker,
            width: element.offsetWidth,
            height: element.offsetHeight,
        };
    }

    /**
     * Finds a place for everything that people read. What has no room waits
     * until someone comes closer. The chosen line goes first.
     */
    private arrange(): void {
        const isChosen = ({ keys }: { keys: string[] }) =>
            this.chosen !== null && keys.includes(this.chosen);
        const readings = [
            ...this.toRead.filter(isChosen),
            ...this.toRead.filter((reading) => !isChosen(reading)),
        ];
        const dots = this.drawn
            .flatMap(({ line }) => line.between)
            .map(({ at }) => {
                const { x, y } = this.map.latLngToLayerPoint(at);

                return { x, y, width: DOT * 2, height: DOT * 2 };
            });

        arrange(
            readings.map(({ width, height, spots }) => ({
                width,
                height,
                spots: spots(),
            })),
            dots,
        ).forEach((spot, index) => {
            const { marker } = readings[index];

            if (spot === null) {
                this.readings.removeLayer(marker);
            } else {
                marker
                    .setLatLng(this.map.layerPointToLatLng([spot.x, spot.y]))
                    .addTo(this.readings);
                marker
                    .getElement()!
                    .classList.toggle('move-chosen', isChosen(readings[index]));
            }
        });

        this.map
            .getPane('overlayPane')!
            .classList.toggle('moves-chosen', this.chosen !== null);
        for (const { line, paths } of this.drawn) {
            for (const path of paths) {
                path.getElement()?.classList.toggle(
                    'move-chosen',
                    line.key === this.chosen,
                );
            }
        }
    }
}

const isRing = ({ between: [one, other] }: MoveLine): boolean =>
    one.name === other.name;
