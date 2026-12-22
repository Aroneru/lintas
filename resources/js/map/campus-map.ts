import type {} from '@geoman-io/leaflet-geoman-free';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { t } from '@/lib/i18n';
import { OutlineEditor, toLatLngs } from '@/map/outline-editor';
import type { EditHandlers } from '@/map/outline-editor';
import { outlineOf } from '@/map/outline';
import { readStyles } from '@/map/styles';
import type { Styles } from '@/map/styles';
import type {
    Building,
    Campus,
    Gate,
    Places,
    Selection,
    Shape,
    Tiles,
    Zone,
} from '@/map/types';
import '../../css/map.css';

type Options = {
    tiles: Tiles;
    onSelect: (selection: Selection | null) => void;
    /** Whether the background fails to load, for example without internet. */
    onTilesFailed: (failed: boolean) => void;
};

const OSM_COPYRIGHT = 'https://www.openstreetmap.org/copyright';

/** Further away than this zoom, codes of zones would cover each other. */
const NEAR = 16;

/**
 * Drawing a shape takes a slow phone about a millisecond. Hundreds of them at
 * once would make a tap wait, so they are drawn in slices of this long. The
 * browser then also paints each new strip of the map in a short moment.
 */
const SLICE_MS = 12;

/** A campus with this few places is drawn at once. */
const FEW = 20;

const keyOf = ({ type, id }: Selection): string => `${type}-${id}`;

/** Lets the browser handle a tap and show what is drawn so far. */
const pause = () => new Promise<void>((resolve) => setTimeout(resolve, 0));

/**
 * The longitude of the first point of an outline, to tell west from east. It
 * is read from the GeoJSON text, so outlines are only read when drawn.
 */
const longitude = (text: string): number =>
    Number(/"coordinates":\[+(-?[\d.]+)/.exec(text)?.[1] ?? 0);

/**
 * The map, without React. It wraps Leaflet, so only this folder knows which
 * library draws the map (ADR 0007).
 */
export class CampusMap {
    private map: L.Map;
    private tiles: L.TileLayer;
    private styles: Styles;
    private still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    private resize = new ResizeObserver(() => this.map.invalidateSize());
    private theme = new MutationObserver(() => this.updateColors());

    private outline = L.layerGroup();
    private zones = L.featureGroup();
    private buildings = L.featureGroup();
    private gates = L.featureGroup();
    private highlight = L.layerGroup();
    private problem = L.layerGroup();

    private campus: Campus | null = null;
    private places: Places | null = null;
    private known = new Map<string, Zone | Building>();
    private selection: Selection | null = null;
    private clicked: string | null = null;
    private editor: OutlineEditor | null = null;
    /** Goes up with each drawing, so an older one stops. */
    private drawing = 0;

    constructor(
        private element: HTMLElement,
        private options: Options,
    ) {
        this.styles = readStyles(element);
        this.map = L.map(element, {
            attributionControl: false,
            zoomControl: false,
            fadeAnimation: !this.still,
            markerZoomAnimation: !this.still,
            zoomAnimation: !this.still,
            minZoom: 11,
            // Hundreds of buildings are much faster on one canvas than as
            // separate elements. A finger is less precise than a mouse.
            renderer: L.canvas({
                padding: 0.3,
                tolerance: matchMedia('(pointer: coarse)').matches ? 8 : 2,
            }),
        });

        this.tiles = this.addTiles();
        this.addControls();

        for (const layer of [
            this.outline,
            this.zones,
            this.buildings,
            this.gates,
            this.highlight,
            this.problem,
        ]) {
            layer.addTo(this.map);
        }

        for (const group of [this.zones, this.buildings, this.gates]) {
            group.bindTooltip(this.tooltip, { sticky: true });
        }

        this.map.on('click', () => this.click(null));
        this.map.on('zoomend', () => {
            element.classList.toggle('map-far', this.isFar());
            this.gates.eachLayer((gate) =>
                (gate as L.CircleMarker).setRadius(this.gateSize()),
            );
        });
        this.resize.observe(element);
        this.theme.observe(document.documentElement, {
            attributeFilter: ['class'],
        });
    }

    /** Draws the outline of a campus. Its places follow a moment later. */
    showCampus(campus: Campus): void {
        const moved = campus.code !== this.campus?.code;
        this.campus = campus;
        this.drawOutline();

        if (moved) {
            this.showPlaces({ zones: [], buildings: [], gates: [], rooms: {} });
            this.select(null);
            this.showWholeCampus(false);
        }
    }

    /**
     * Draws the zones, buildings and gates of the campus. Hundreds of them are
     * drawn in slices, and a newer call stops an older one.
     */
    showPlaces(places: Places): void {
        const drawing = ++this.drawing;
        this.places = places;
        this.known.clear();
        this.zones.clearLayers();
        this.buildings.clearLayers();
        this.gates.clearLayers();

        // Known before they are drawn, so a place can be marked right away.
        for (const zone of places.zones) {
            this.known.set(`zone-${zone.id}`, zone);
        }

        for (const building of places.buildings) {
            this.known.set(`building-${building.id}`, building);
        }

        this.drawHighlight();

        // Neighbours are drawn together. The map redraws the part where
        // something new is, with all that is drawn there already: a strip
        // of the campus, and not the whole of it again for each slice.
        const buildings = places.buildings
            .map((building) => ({ building, west: longitude(building.shape) }))
            .sort((one, other) => one.west - other.west)
            .map(({ building }) => building);

        void this.inSlices(drawing, [
            ...places.zones.map((zone) => () => this.drawZone(zone)),
            ...buildings.map(
                (building) => () => this.drawBuilding(building, places.rooms),
            ),
            ...places.gates.map((gate) => () => this.drawGate(gate)),
        ]);
    }

    /** Marks a place, and moves the map if it isn't in sight. */
    select(selection: Selection | null): void {
        const key = selection && keyOf(selection);
        const isNew = key !== (this.selection && keyOf(this.selection));
        const shape = this.shapeOf(key);

        // A place that isn't loaded yet counts as new once it is.
        this.selection = shape ? selection : null;
        this.drawHighlight();

        if (shape && isNew && key !== this.clicked) {
            this.moveToShape(shape);
        }

        this.clicked = null;
    }

    showWholeCampus(animate = true): void {
        if (this.campus) {
            this.map.fitBounds(
                L.polygon(toLatLngs(this.campus.shape)).getBounds(),
                { padding: [16, 16], animate: animate && !this.still },
            );
        }
    }

    retryTiles(): void {
        this.tiles.redraw();
    }

    /**
     * Lets someone change an outline, or draw one if there is none yet. Until
     * stopEditing() nothing can be selected on the map.
     */
    edit(shape: Shape | null, handlers: EditHandlers): OutlineEditor {
        this.stopEditing();

        for (const group of [this.zones, this.buildings, this.gates]) {
            group.closeTooltip();
        }

        this.editor = new OutlineEditor(this.map, this.styles, handlers);
        this.drawHighlight();
        void this.editor.start(shape);

        return this.editor;
    }

    stopEditing(): void {
        this.editor?.stop();
        this.editor = null;
        this.markProblem(null);
        this.drawHighlight();
    }

    /** Shows the place where an outline crosses itself. */
    markProblem(place: [longitude: number, latitude: number] | null): void {
        this.problem.clearLayers();

        if (place) {
            const [longitude, latitude] = place;

            L.marker([latitude, longitude], {
                icon: L.divIcon({
                    className: 'map-problem',
                    iconSize: [28, 28],
                }),
                interactive: false,
                keyboard: false,
                pmIgnore: true,
            })
                .bindTooltip(text(t('outline.crossing_here')), {
                    permanent: true,
                    direction: 'top',
                    offset: [0, -14],
                })
                .addTo(this.problem);

            this.map.setView(
                [latitude, longitude],
                Math.max(this.map.getZoom(), 18),
                { animate: !this.still },
            );
        }
    }

    /** Moves to a shape, unless it is in sight and large enough to see. */
    moveToShape(shape: Shape): void {
        const bounds = L.polygon(toLatLngs(shape)).getBounds();
        const inSight = !this.isFar() && this.map.getBounds().contains(bounds);

        if (!inSight) {
            this.map.fitBounds(bounds, {
                animate: !this.still,
                maxZoom: 18,
                padding: [48, 48],
            });
        }
    }

    remove(): void {
        this.drawing++;
        this.stopEditing();
        this.theme.disconnect();
        this.resize.disconnect();
        // Leaflet ends a zoom 250 ms after it began. On a map that is gone by
        // then, that would fail.
        (this.map as unknown as { _animatingZoom: boolean })._animatingZoom =
            false;
        this.map.remove();
    }

    private isFar(): boolean {
        return this.map.getZoom() < NEAR;
    }

    /** Far away, gates would hide the buildings around them. */
    private gateSize(): number {
        return this.isFar() ? 3 : 5;
    }

    private addTiles(): L.TileLayer {
        const { url, attribution, max_zoom } = this.options.tiles;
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
            .on('load', () =>
                this.options.onTilesFailed(failed > 0 && loaded === 0),
            )
            .addTo(this.map);
    }

    private addControls(): void {
        const attribution = L.control.attribution({
            prefix: '<a href="https://leafletjs.com">Leaflet</a>',
        });

        // The shapes come from OpenStreetMap too, also with other tiles.
        if (!this.options.tiles.attribution.includes(OSM_COPYRIGHT)) {
            attribution.addAttribution(
                `<a href="${OSM_COPYRIGHT}">${t('map.shapes_by')}</a>`,
            );
        }

        attribution.addTo(this.map);

        L.control
            .zoom({
                position: 'topright',
                zoomInTitle: t('map.zoom_in'),
                zoomOutTitle: t('map.zoom_out'),
            })
            .addTo(this.map);
        L.control.scale({ imperial: false }).addTo(this.map);
    }

    private drawOutline(): void {
        this.outline.clearLayers();

        if (this.campus) {
            L.polygon(toLatLngs(this.campus.shape), {
                ...this.styles.campus,
                interactive: false,
                pmIgnore: true,
            }).addTo(this.outline);
        }
    }

    private async inSlices(
        drawing: number,
        steps: (() => void)[],
    ): Promise<void> {
        const atOnce = steps.length <= FEW;
        let next = 0;

        while (next < steps.length) {
            // Also the first slice waits: the page has just had a lot to do
            // with the places that came in.
            if (!atOnce) {
                await pause();

                if (drawing !== this.drawing) {
                    return;
                }
            }

            const until = performance.now() + SLICE_MS;

            do {
                steps[next++]();
            } while (
                next < steps.length &&
                (atOnce || performance.now() < until)
            );

            this.keepOnTop();
        }
    }

    private drawZone(zone: Zone): void {
        // A campus that isn't divided has one zone with the same outline.
        if (zone.shape_source === 'campus') {
            return;
        }

        const layer = this.polygon(
            outlineOf(zone),
            this.styles[zone.shape_source === 'estimate' ? 'estimate' : 'zone'],
            { type: 'zone', id: zone.id },
            zone.name,
        ).addTo(this.zones);

        this.label(zone.code, layer.getBounds().getCenter()).addTo(this.zones);
    }

    private drawBuilding(building: Building, rooms: Places['rooms']): void {
        this.polygon(
            outlineOf(building),
            this.styles[building.id in rooms ? 'rooms' : 'building'],
            { type: 'building', id: building.id },
            building.name ?? building.code ?? t('map.unnamed'),
        ).addTo(this.buildings);
    }

    private drawGate(gate: Gate): void {
        const [longitude, latitude] = gate.location;

        L.circleMarker([latitude, longitude], {
            ...this.styles.gate,
            radius: this.gateSize(),
            pmIgnore: true,
            title: gate.name ?? t('map.gate'),
        } as L.CircleMarkerOptions).addTo(this.gates);
    }

    /** What was drawn last is on top, so these are moved up again. */
    private keepOnTop(): void {
        this.highlight.eachLayer((layer) => (layer as L.Path).bringToFront());
        this.editor?.bringToFront();
    }

    private shapeOf(key: string | null): Shape | undefined {
        const place = key ? this.known.get(key) : undefined;

        return place && outlineOf(place);
    }

    /** The chosen place, except while its outline is being changed. */
    private drawHighlight(): void {
        this.highlight.clearLayers();
        const shape = this.shapeOf(this.selection && keyOf(this.selection));

        if (shape && !this.editor) {
            L.polygon(toLatLngs(shape), {
                ...this.styles.selected,
                // Buildings in a chosen zone stay visible.
                fillOpacity: this.selection?.type === 'zone' ? 0.2 : 0.75,
                interactive: false,
                pmIgnore: true,
            }).addTo(this.highlight);
        }
    }

    private polygon(
        shape: Shape,
        style: L.PathOptions,
        selection: Selection,
        title: string,
    ): L.Polygon {
        return L.polygon(toLatLngs(shape), {
            ...style,
            pmIgnore: true,
            title,
        } as L.PolylineOptions).on('click', (event) => {
            // While someone draws, a click on a shape is a point of the drawing.
            if (!this.editor) {
                L.DomEvent.stopPropagation(event);
                this.click(selection);
            }
        });
    }

    private label(code: string, place: L.LatLng): L.Marker {
        const plate = text(code);
        plate.className = 'plate';

        return L.marker(place, {
            icon: L.divIcon({
                className: 'map-label',
                html: plate,
                iconSize: [90, 22],
            }),
            interactive: false,
            keyboard: false,
            pmIgnore: true,
        });
    }

    private click(selection: Selection | null): void {
        if (!this.editor) {
            this.clicked = selection && keyOf(selection);
            this.options.onSelect(selection);
        }
    }

    private updateColors(): void {
        const styles = readStyles(this.element);

        // Other classes of the page can change too, not only the theme.
        // Drawing hundreds of shapes again would make a phone wait.
        if (JSON.stringify(styles) === JSON.stringify(this.styles)) {
            return;
        }

        this.styles = styles;
        this.drawOutline();

        if (this.places) {
            this.showPlaces(this.places);
        }
    }

    private tooltip = (layer: L.Layer): HTMLElement =>
        text((layer.options as { title?: string }).title ?? '');
}

/** People type names, so they must never be read as HTML. */
function text(value: string): HTMLElement {
    const element = document.createElement('span');
    element.textContent = value;

    return element;
}
