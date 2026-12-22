import type { MultiPolygon, Polygon } from 'geojson';

/** An outline in GeoJSON. Points are [longitude, latitude]. */
export type Shape = Polygon | MultiPolygon;

/** See app/Gis/Enums/ShapeSource.php. */
export type ShapeSource = 'osm' | 'estimate' | 'campus' | 'manual';

/** A campus in the line that connects them all. */
export type CampusStop = {
    code: string;
    name: string;
    city: string;
    /** Straight distance to the next campus, null for the last one. */
    next_km: number | null;
};

export type Campus = {
    code: string;
    name: string;
    city: string;
    address: string;
    main_units: string;
    current_use: string;
    official_area_ha: number | null;
    boundary_confidence: 'high' | 'medium' | 'low';
    source_url: string;
    shape: Shape;
    shape_source: ShapeSource;
    area_m2: number;
    updated_at: string;
};

export type Zone = {
    id: number;
    code: string;
    name: string;
    /** GeoJSON text, read with outlineOf(). */
    shape: string;
    shape_source: ShapeSource;
    area_m2: number;
    updated_at: string;
};

/** Empty values are left out, because most buildings have neither name nor code. */
export type Building = {
    id: number;
    zone_id?: number;
    name?: string;
    code?: string;
    other_names?: string;
    levels?: number;
    /** GeoJSON text, read with outlineOf(). */
    shape: string;
    shape_source: ShapeSource;
    area_m2: number;
    updated_at: string;
};

export type Gate = {
    id: number;
    name?: string;
    kind: string;
    position: 'boundary' | 'inside';
    location: [longitude: number, latitude: number];
};

export type Places = {
    zones: Zone[];
    buildings: Building[];
    gates: Gate[];
    /** How many rooms a building has. Buildings without rooms are left out. */
    rooms: Record<number, number>;
};

export type Selection = { type: 'zone' | 'building'; id: number };

export type Tiles = { url: string; attribution: string; max_zoom: number };
