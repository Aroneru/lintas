import L from 'leaflet';
import { BaseMap } from '@/map/base-map';
import type { MapOptions } from '@/map/base-map';

/**
 * A map that is one part of a long page. On a touch screen one finger moves the
 * page and two move the map, and the wheel only zooms after someone chose the
 * map. Its lines are SVG, so their looks, also in the dark, are in
 * resources/css.
 */
export abstract class PageMap extends BaseMap {
    constructor(
        element: HTMLElement,
        options: MapOptions,
        credit: string,
        more: L.MapOptions = {},
    ) {
        super(element, options, credit, {
            dragging: !matchMedia('(pointer: coarse)').matches,
            scrollWheelZoom: false,
            renderer: new L.SVG({ padding: 0.5 }),
            ...more,
        });

        this.map.on('focus', () => this.map.scrollWheelZoom.enable());
        this.map.on('blur', () => this.map.scrollWheelZoom.disable());
    }

    /** Moves to everything that this map is about. */
    abstract showAll(animate?: boolean): void;

    /** On a phone the map is above or below the list that goes with it. */
    scrollIntoView(): void {
        this.element.scrollIntoView({
            block: 'nearest',
            behavior: this.still ? 'auto' : 'smooth',
        });
    }

    protected moveTo(bounds: L.LatLngBounds, animate: boolean): void {
        // More room above, where names and buttons are.
        this.map.fitBounds(bounds, {
            paddingTopLeft: [40, 48],
            paddingBottomRight: [40, 32],
            maxZoom: 18,
            animate,
        });
    }
}
