<?php

namespace App\Gis\Enums;

enum ShapeSource: string
{
    /** Copied from OpenStreetMap. */
    case Osm = 'osm';

    /** A rough guess around a building, waiting for someone who knows the place. */
    case Estimate = 'estimate';

    /** The same outline as the campus. */
    case Campus = 'campus';

    /** Drawn or corrected in Lintas. */
    case Manual = 'manual';
}
