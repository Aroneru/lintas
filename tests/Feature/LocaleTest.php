<?php

use App\Models\User;
use Illuminate\Support\Facades\File;

it('shows pages in Indonesian by default', function () {
    $this->get('/login')->assertOk()->assertSee('lang="id"', false);
});

it('remembers the language a guest chooses', function () {
    $response = $this->from('/login')->put('/locale', ['locale' => 'en'])->assertRedirect('/login');

    $this->withCookie('locale', $response->getCookie('locale')->getValue())
        ->get('/login')
        ->assertSee('lang="en"', false);
});

it('saves the language with the account, so it also applies on another device', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->put('/locale', ['locale' => 'en'])->assertRedirect();

    expect($user->fresh()->locale)->toBe('en');
    $this->flushSession();
    $this->actingAs($user->fresh())->get('/dashboard')->assertSee('lang="en"', false);
});

it('refuses a language that does not exist', function () {
    $this->from('/login')->put('/locale', ['locale' => 'fr'])->assertSessionHasErrors('locale');
    $this->withCookie('locale', 'fr')->get('/login')->assertSee('lang="id"', false);
});

it('gives form errors in the chosen language', function () {
    $this->post('/login', [])->assertSessionHasErrors(['email' => 'Email wajib diisi.']);
    $this->withCookie('locale', 'en')->post('/login', [])
        ->assertSessionHasErrors(['email' => 'The email field is required.']);
});

it('has a name for the same form fields in both languages', function () {
    expect(array_keys(trans('validation.attributes', locale: 'en')))
        ->toEqualCanonicalizing(array_keys(trans('validation.attributes', locale: 'id')));
});

it('translates every text that PHP uses', function () {
    $texts = array_keys(json_decode(File::get(lang_path('id.json')), true));
    $used = collect(File::allFiles(app_path()))
        ->flatMap(function ($file) {
            preg_match_all("/(?:__|trans_choice)\('([a-z_]+\.[a-z_.]+)'/", $file->getContents(), $matches);

            return $matches[1];
        })
        ->unique()
        ->reject(fn (string $key) => trans()->has($key, 'id', false));

    expect($texts)->not->toBeEmpty()
        ->and($used->values()->all())->toBe([]);
});
