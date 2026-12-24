<?php

namespace App\Http\Requests\Travel;

use App\Gis\Models\Zone;
use Illuminate\Auth\Access\Response;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Foundation\Http\FormRequest;

/**
 * @mixin FormRequest
 */
trait ForTwoZones
{
    /**
     * Nobody travels to another region between two classes, and the settings
     * say how long it takes inside a zone.
     */
    public function authorize(#[RouteParameter('from')] Zone $from, #[RouteParameter('to')] Zone $to): Response
    {
        return $from->isNot($to) && $from->campus->region === $to->campus->region
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
