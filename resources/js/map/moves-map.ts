import L from 'leaflet';
import { t } from '@/lib/i18n';
import type { Point } from '@/map/arcs';
import { arrange } from '@/map/arrange';
import { label, text } from '@/map/base-map';
import type { MapOptions } from '@/map/base-map';
import { isRing, nearby, waysOf } from '@/map/move-ways';
import { PageMap } from '@/map/page-map';
import { countOf, lookOf, widthOf, worstLevel } from '@/schedules/moves';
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

type Size = { width: number; height: number };

/** Something to read that moves aside for others. */
type Reading = Size & {
    marker: L.Marker;
    /** Where it can be at the current zoom, the best spot first. */
    spots: (size: Size) => Point[];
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
        this.drawn = waysOf(lines, (at) => this.map.project(at, ZOOM)).map(
            (way, index) =>
                this.path(
                    lines[index],
                    way.map(({ x, y }) => this.map.unproject([x, y], ZOOM)),
                    onChoose,
                ),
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
        const ways = nearby(this.drawn).flatMap(({ way }) => way);

        if (ways.length > 0) {
            this.moveTo(L.latLngBounds(ways), animate);
        }
    }

    private path(
        line: MoveLine,
        way: L.LatLng[],
        onChoose: (key: string) => void,
    ): Drawn {
        const level = worstLevel(line);
        const weight = widthOf(line);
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
        this.measure();
    }

    /**
     * All at once. Each time after something was added, the browser would have
     * to work out the whole page again to answer how large something is.
     */
    private measure(): void {
        for (const reading of this.toRead) {
            const element = reading.marker.getElement()!
                .firstElementChild as HTMLElement;
            reading.width = element.offsetWidth;
            reading.height = element.offsetHeight;
        }
    }

    private name({ short, at }: MovePlace, key: string): Reading {
        return {
            ...this.add(label(short, at)),
            keys: [key],
            spots: ({ width, height }) => {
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

    /** Puts something on the map. How large it is there comes later. */
    private add(marker: L.Marker): Size & { marker: L.Marker } {
        return { marker: marker.addTo(this.readings), width: 0, height: 0 };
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
                spots: spots({ width, height }),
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
