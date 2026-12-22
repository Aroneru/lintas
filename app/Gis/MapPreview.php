<?php

namespace App\Gis;

use App\Gis\Models\Campus;
use Illuminate\Support\Facades\DB;

/**
 * A drawing of a campus with its zones and buildings, for the moment before
 * its map is ready. On a slow phone the map needs seconds for its code and its
 * background. The drawing is part of the page: as a file of its own it shared
 * a slow connection with the scripts and came only after two seconds.
 *
 * It is drawn in the projection of the map (Web Mercator, EPSG:3857), in whole
 * metres, framed like the first view of the map and in the colours of
 * resources/css/map.css. The page turns it around for the dark theme, as it
 * does with the background of the map.
 */
class MapPreview
{
    /**
     * Browsers count a picture at the size it is shown only if it is at least
     * that large itself.
     */
    private const int SIZE = 1600;

    /**
     * @var array<string, string> What each path looks like, as on the map. In
     *                            single quotes, which a page doesn't escape.
     */
    private const array LOOKS = [
        'outline' => "fill='none' stroke='#0b4636' stroke-width='3'",
        'zones' => "fill='#0f5c47' fill-opacity='.08' stroke='#0f5c47' stroke-width='2' stroke-dasharray='8 5'",
        'estimates' => "fill='#0f5c47' fill-opacity='.08' stroke='#0f5c47' stroke-width='3' stroke-dasharray='1 6'",
        'buildings' => "fill='#7c8f91' fill-opacity='.45' stroke='#4c5f62' stroke-width='1'",
    ];

    /**
     * The drawing as the address of a picture. Only "#" needs escaping, as it
     * would end the address.
     */
    public function dataUri(Campus $campus): string
    {
        return 'data:image/svg+xml,'.str_replace('#', '%23', $this->svg($campus));
    }

    /**
     * The drawing as SVG. Its frame is the outline of the campus, with a
     * little room for the lines along the edges.
     */
    public function svg(Campus $campus): string
    {
        // Each step is "materialized": worked out once. Otherwise PostgreSQL
        // moves the outline again for every building, 80 times slower.
        $drawing = DB::selectOne(<<<'SQL'
            with campus as materialized (
                select ST_Transform(shape, 3857) as shape from campuses where id = ?
            ), frame as materialized (
                select shape,
                    ceil(greatest(ST_XMax(shape) - ST_XMin(shape), ST_YMax(shape) - ST_YMin(shape)) / 100) as room,
                    ST_XMin(shape) as west, ST_YMax(shape) as north,
                    ST_XMax(shape) - ST_XMin(shape) as width, ST_YMax(shape) - ST_YMin(shape) as height
                from campus
            ), moved as materialized (
                -- SVG counts down from the top, so PostGIS turns y around.
                select shape, room, ceil(width + 2 * room) as width, ceil(height + 2 * room) as height,
                    room - west as dx, -north - room as dy
                from frame
            )
            select width, height,
                ST_AsSVG(ST_Translate(shape, dx, dy), 1, 0) as outline,
                (select string_agg(ST_AsSVG(ST_Translate(ST_Transform(zones.shape, 3857), dx, dy), 1, 0), ' ')
                    from zones where campus_id = ? and shape_source not in ('campus', 'estimate')) as zones,
                (select string_agg(ST_AsSVG(ST_Translate(ST_Transform(zones.shape, 3857), dx, dy), 1, 0), ' ')
                    from zones where campus_id = ? and shape_source = 'estimate') as estimates,
                (select string_agg(ST_AsSVG(ST_Translate(ST_Transform(buildings.shape, 3857), dx, dy), 1, 0), ' ')
                    from buildings where campus_id = ?) as buildings
            from moved
            SQL, array_fill(0, 4, $campus->id));

        $width = (int) $drawing->width;
        $height = (int) $drawing->height;
        $scale = self::SIZE / max($width, $height, 1);
        $paths = '';

        // In the order the map draws them, so buildings lie on top.
        foreach (self::LOOKS as $kind => $look) {
            if ($drawing->{$kind} !== null) {
                $paths .= "<path id='{$kind}' {$look} vector-effect='non-scaling-stroke' d='{$drawing->{$kind}}'/>";
            }
        }

        return sprintf(
            "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 %d %d' width='%d' height='%d' stroke-linecap='round' stroke-linejoin='round'>%s</svg>",
            $width,
            $height,
            (int) round($width * $scale),
            (int) round($height * $scale),
            $paths,
        );
    }
}
