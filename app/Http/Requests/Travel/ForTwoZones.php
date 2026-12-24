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
    public function authorize(#[RouteParameter('from')] Zone $from, #[RouteParameter('to')] Zone $to): Response
    {
        return $from->reaches($to) ? Response::allow() : Response::denyAsNotFound();
    }
}
