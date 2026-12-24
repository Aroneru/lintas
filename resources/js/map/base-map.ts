import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { t } from '@/lib/i18n';
import type { Tiles } from '@/map/types';
import '../../css/map.css';

export type MapOptions = {
    tiles: Tiles;
    /** Whether the background fails to load, for example without internet. */
    onTilesFailed: (failed: boolean) => void;
};

const OSM_COPYRIGHT = 'https://www.openstreetmap.org/copyright';

/**
 * What our maps have in common: the background, the controls, and a size that
 * follows the page. They wrap Leaflet without React, so only this folder knows
 * which library draws them (ADR 0007).
 */
export abstract class BaseMap {
    protected map: L.Map;
    /** Whether this person asked their device for less movement. */
    protected still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    private background: L.TileLayer;
    private resize = new ResizeObserver(() => this.map.invalidateSize());

    /**
     * @param credit Says that what we draw comes from OpenStreetMap too, for
     * when the background comes from someone else
     */
    constructor(
        protected element: HTMLElement,
        { tiles, onTilesFailed }: MapOptions,
        credit: string,
        options: L.MapOptions,
    ) {
        this.map = L.map(element, {
            attributionControl: false,
            zoomControl: false,
            fadeAnimation: !this.still,
            markerZoomAnimation: !this.still,
            zoomAnimation: !this.still,
            minZoom: 11,
            ...options,
        });
        this.background = this.addBackground(tiles, onTilesFailed);
        this.addControls(tiles.attribution, credit);
        this.resize.observe(element);
    }

    retryTiles(): void {
        this.background.redraw();
    }

    remove(): void {
        this.resize.disconnect();
        // Leaflet ends a zoom 250 ms after it began. On a map that is gone by
        // then, that would fail.
        (this.map as unknown as { _animatingZoom: boolean })._animatingZoom =
            false;
        this.map.remove();
    }

    private addBackground(
        { url, attribution, max_zoom }: Tiles,
        onFailed: (failed: boolean) => void,
    ): L.TileLayer {
        let loaded = 0;
        let failed = 0;

        return L.tileLayer(url, {
            attribution,
            maxNativeZoom: max_zoom,
            maxZoom: 20,
            // OpenStreetMap only serves tiles to sites that say who they are.
            referrerPolicy: 'strict-origin-when-cross-origin',
        })
            .on('loading', () => {
                loaded = 0;
                failed = 0;
            })
            .on('tileload', () => loaded++)
            .on('tileerror', () => failed++)
            .on('load', () => onFailed(failed > 0 && loaded === 0))
            .addTo(this.map);
    }

    private addControls(attribution: string, credit: string): void {
        const credits = L.control.attribution({
            prefix: '<a href="https://leafletjs.com">Leaflet</a>',
        });

        if (!attribution.includes(OSM_COPYRIGHT)) {
            credits.addAttribution(`<a href="${OSM_COPYRIGHT}">${credit}</a>`);
        }

        credits.addTo(this.map);

        L.control
            .zoom({
                position: 'topright',
                zoomInTitle: t('map.zoom_in'),
                zoomOutTitle: t('map.zoom_out'),
            })
            .addTo(this.map);
        L.control.scale({ imperial: false }).addTo(this.map);
    }
}

/** People type names, so they must never be read as HTML. */
export function text(value: string): HTMLElement {
    const element = document.createElement('span');
    element.textContent = value;

    return element;
}

/** A name on the map, in the look of a public-transport plate. */
export function label(
    name: string,
    place: L.LatLngExpression,
    options: L.DivIconOptions = {},
): L.Marker {
    const plate = text(name);
    plate.className = 'plate';

    return L.marker(place, {
        icon: L.divIcon({
            iconSize: [90, 22],
            ...options,
            className: `map-label ${options.className ?? ''}`.trim(),
            html: plate,
        }),
        interactive: false,
        keyboard: false,
        pmIgnore: true,
    });
}
