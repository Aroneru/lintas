import type {} from '@geoman-io/leaflet-geoman-free';
import L from 'leaflet';
import { simplify } from '@/map/shape-text';
import type { Styles } from '@/map/styles';
import type { Shape } from '@/map/types';

export type EditHandlers = {
    /** After every change. */
    onShape: (shape: Shape) => void;
    /** The number of points while someone draws a new outline, otherwise null. */
    onDrawing: (points: number | null) => void;
    /** A point was refused, because lines would cross. */
    onCrossing: () => void;
    /** The drawing tools couldn't be loaded. */
    onFailed: () => void;
};

export const toLatLngs = (shape: Shape): L.LatLng[][] | L.LatLng[][][] =>
    L.GeoJSON.coordsToLatLngs(
        shape.coordinates,
        shape.type === 'Polygon' ? 1 : 2,
    ) as L.LatLng[][] | L.LatLng[][][];

/** The parts of Geoman that only its own toolbar uses. */
type DrawTool = { _removeLastVertex: () => void; _finishShape: () => void };

/**
 * Changes one outline, or draws a new one. Leaflet-Geoman does the work and is
 * only downloaded when someone starts editing.
 */
export class OutlineEditor {
    private layer: L.Polygon | null = null;
    private points = 0;
    private dragging = false;
    private stopped = false;

    constructor(
        private map: L.Map,
        private styles: Styles,
        private handlers: EditHandlers,
    ) {}

    /** Begins with this outline, or with drawing if there is none. */
    async start(shape: Shape | null): Promise<void> {
        try {
            await import('@geoman-io/leaflet-geoman-free');
        } catch {
            this.handlers.onFailed();

            return;
        }

        if (this.stopped) {
            return;
        }

        // The map is older than Geoman, so it doesn't have its tools yet.
        L.PM.reInitLayer(this.map as unknown as L.Layer);
        this.map.on('pm:drawstart', this.onDrawStart);
        this.map.on('pm:create', this.onDrawn);
        this.map.on('pm:intersect', this.handlers.onCrossing);

        if (shape) {
            this.replace(shape);
        } else {
            this.draw();
        }
    }

    /** Removes the outline and lets the person draw a new one. */
    draw(): void {
        if (!this.map.pm) {
            return;
        }

        this.removeLayer();
        this.map.pm.disableDraw();

        const { color, weight } = this.styles.editing;
        this.map.pm.enableDraw('Polygon', {
            allowSelfIntersection: false,
            finishOnEnter: true,
            snappable: false,
            tooltips: false,
            pathOptions: { ...this.styles.editing, pmIgnore: true },
            templineStyle: { color, weight },
            hintlineStyle: { color, weight, dashArray: '4 6' },
        });
    }

    /** Shows this outline with its points, for example after typing coordinates. */
    replace(shape: Shape): void {
        if (!this.map.pm) {
            return;
        }

        this.map.pm.disableDraw();
        this.removeLayer();
        this.points = 0;
        this.handlers.onDrawing(null);

        this.layer = L.polygon(toLatLngs(shape), {
            ...this.styles.editing,
            interactive: false,
        }).addTo(this.map);

        this.layer.on('pm:markerdragstart', () => {
            this.dragging = true;
        });
        this.layer.on('pm:markerdragend', ({ intersectionReset }) => {
            this.dragging = false;

            if (intersectionReset) {
                this.handlers.onCrossing();
            }
        });
        this.layer.on('pm:intersect', () => {
            if (!this.dragging) {
                this.handlers.onCrossing();
            }
        });
        // Geoman may still put a point back right after this event.
        this.layer.on('pm:edit pm:vertexremoved', () =>
            queueMicrotask(this.report),
        );

        this.layer.pm.enable({
            allowSelfIntersection: false,
            draggable: false,
            removeLayerBelowMinVertexCount: false,
            snappable: false,
        });
    }

    undoPoint(): void {
        if (this.points > 1) {
            this.drawTool()._removeLastVertex();
        } else {
            this.draw();
        }
    }

    finish(): void {
        this.drawTool()._finishShape();
    }

    bringToFront(): void {
        this.layer?.bringToFront();
    }

    stop(): void {
        this.stopped = true;
        this.map.off('pm:drawstart', this.onDrawStart);
        this.map.off('pm:create', this.onDrawn);
        this.map.off('pm:intersect', this.handlers.onCrossing);
        this.map.pm?.disableDraw();
        this.removeLayer();
    }

    private drawTool(): DrawTool {
        return (this.map.pm.Draw as unknown as Record<'Polygon', DrawTool>)
            .Polygon;
    }

    private removeLayer(): void {
        this.layer?.pm.disable();
        this.layer?.remove();
        this.layer = null;
    }

    private report = (): void => {
        if (this.layer) {
            this.handlers.onShape(
                simplify(this.layer.toGeoJSON(7).geometry as Shape),
            );
        }
    };

    private onDrawStart = ({ workingLayer }: { workingLayer: L.Layer }) => {
        const count = () => {
            this.points = (
                (workingLayer as L.Polyline).getLatLngs() as L.LatLng[]
            ).length;
            this.handlers.onDrawing(this.points);
        };

        this.points = 0;
        this.handlers.onDrawing(0);
        workingLayer.on('pm:vertexadded pm:vertexremoved', count);
    };

    private onDrawn = ({ layer }: { layer: L.Layer }) => {
        const shape = (layer as L.Polygon).toGeoJSON(7).geometry as Shape;

        layer.remove();
        this.replace(shape);
        this.report();
    };
}
