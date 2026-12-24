import L from 'leaflet';
import { t } from '@/lib/i18n';
import { BaseMap, label } from '@/map/base-map';
import type { MapOptions } from '@/map/base-map';
import { decode } from '@/map/polyline';
import type { RouteStep } from '@/travel/types';

/** Further away than this zoom, names of pick-up points would cover the rest. */
const NEAR = 17;

/**
 * The way from one class to the next. Its lines are SVG, so their looks, also
 * in the dark, are in resources/css/map.css.
 */
export class RouteMap extends BaseMap {
    private route = L.layerGroup();
    /** The part of the map that each step needs. */
    private steps: L.LatLngBounds[] = [];

    constructor(element: HTMLElement, options: MapOptions) {
        super(element, options, t('travel.route_by'), {
            // The map is one part of a long page. On a touch screen one finger
            // moves the page and two move the map, and the wheel only zooms
            // after someone chose the map.
            dragging: !matchMedia('(pointer: coarse)').matches,
            scrollWheelZoom: false,
            renderer: new L.SVG({ padding: 0.5 }),
        });
        this.route.addTo(this.map);

        this.map.on('focus', () => this.map.scrollWheelZoom.enable());
        this.map.on('blur', () => this.map.scrollWheelZoom.disable());
        this.map.on('zoomend', () =>
            element.classList.toggle('map-far', this.map.getZoom() < NEAR),
        );
    }

    /** Draws a route in place of the one before, and shows all of it. */
    show(steps: RouteStep[], names: { from: string; to: string }): void {
        const lines = steps.map(({ line }) => decode(line));
        this.steps = lines.map((line) => L.latLngBounds(line));
        this.route.clearLayers();

        for (const line of lines) {
            this.draw(line, 'route-casing');
        }

        lines.forEach((line, index) =>
            this.draw(line, `route-by-${steps[index].by}`),
        );

        steps.forEach(({ to }, index) => {
            if (to !== null) {
                this.stop(lines[index].at(-1)!, to, 'route-change');
            }
        });
        this.stop(lines[0][0], names.from, 'route-start');
        this.stop(lines.at(-1)!.at(-1)!, names.to, 'route-end');

        this.showAll(false);
    }

    /** Moves to one step. On a phone the map is below the list of steps. */
    showStep(step: number): void {
        this.moveTo(this.steps[step], !this.still);
        this.element.scrollIntoView({
            block: 'nearest',
            behavior: this.still ? 'auto' : 'smooth',
        });
    }

    showAll(animate = !this.still): void {
        this.moveTo(
            this.steps.reduce(
                (all, step) => all.extend(step),
                L.latLngBounds([]),
            ),
            animate,
        );
    }

    private moveTo(bounds: L.LatLngBounds, animate: boolean): void {
        // More room above, where the names of start and end are.
        this.map.fitBounds(bounds, {
            paddingTopLeft: [40, 48],
            paddingBottomRight: [40, 32],
            maxZoom: 18,
            animate,
        });
    }

    private draw(line: L.LatLngExpression[], className: string): void {
        L.polyline(line, { className, interactive: false }).addTo(this.route);
    }

    private stop(
        place: L.LatLngExpression,
        name: string,
        className: string,
    ): void {
        L.circleMarker(place, {
            className,
            radius: className === 'route-change' ? 5 : 7,
            interactive: false,
        }).addTo(this.route);

        // Pick-up points are close to start and end, so their names go below.
        label(name, place, {
            className,
            iconAnchor: [45, className === 'route-change' ? -10 : 34],
        }).addTo(this.route);
    }
}
