<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(fn () => config(['inertia.ssr' => ['enabled' => true, 'url' => 'http://drawer', 'ensure_bundle_exists' => false]]));

it('shows the page that the server drew, in the language of the visitor', function () {
    Http::fake(['drawer/render' => Http::response(['head' => [], 'body' => '<h1>Drawn</h1>'])]);

    $this->get('/login')->assertOk()->assertSee('<h1>Drawn</h1>', false);

    Http::assertSent(fn ($request) => $request['props']['locale'] === 'id');
});

it('leaves it to the browser when the server cannot draw, and writes that down without personal data', function (Closure $problem, string $reason) {
    Http::fake(['drawer/render' => $problem]);
    Log::spy();

    $this->get('/login')->assertOk()->assertInertia(fn ($page) => $page->component('auth/login'));

    Log::shouldHaveReceived('warning')->once()->with(Mockery::type('string'), ['page' => 'auth/login', 'error' => $reason]);
})->with([
    'a mistake in a page' => [fn () => Http::response(['error' => 'window is not defined'], 500), 'window is not defined'],
    'the program is not running' => [fn () => throw new ConnectionException('Connection refused'), 'Connection refused'],
]);
