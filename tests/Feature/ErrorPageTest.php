<?php

use App\Academic\Models\Room;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    // Failing on purpose, in a page like the others.
    Route::middleware('web')->group(function () {
        Route::any('test/broken', fn () => throw new RuntimeException('secret detail'));
        Route::any('test/expired', fn () => throw new TokenMismatchException);
        Route::any('test/busy', fn () => abort(429, headers: ['Retry-After' => 30]));
    });
});

function isErrorPage(int $status, bool $signedIn): Closure
{
    return fn (AssertableInertia $page) => $page
        ->component('error')
        ->where('status', $status)
        ->where('signedIn', $signedIn);
}

it('shows a page when an address does not exist', function () {
    $this->get('/tidak-ada')
        ->assertNotFound()
        ->assertSee('<html lang="id"', false)
        ->assertInertia(isErrorPage(404, signedIn: false));
});

it('uses the language of the reader', function () {
    $this->actingAs(User::factory()->create(['locale' => 'en']));

    // The server needs to know it too, to draw the page.
    $this->get('/not-there')
        ->assertNotFound()
        ->assertSee('<html lang="en"', false)
        ->assertInertia(fn (AssertableInertia $page) => $page->where('locale', 'en'));
    // Laravel looks up the room before most of our own code runs.
    $this->get('/rooms/999999')
        ->assertNotFound()
        ->assertSee('<html lang="en"', false)
        ->assertInertia(isErrorPage(404, signedIn: true));
});

it('treats an address with a wrong number like a page that does not exist', function (string $url) {
    $this->actingAs(User::factory()->withRole(...Role::cases())->create());

    $this->get($url)->assertNotFound()->assertInertia(isErrorPage(404, signedIn: true));
    $this->delete($url)->assertNotFound();
})->with(['/rooms/abc', '/rooms/1.5', '/rooms/99999999999999999999', '/map/zones/abc', '/users/abc']);

it('says when someone may not open a page', function () {
    $this->actingAs(User::factory()->withRole(Role::Student)->create())
        ->get(route('users.index'))
        ->assertForbidden()
        ->assertInertia(isErrorPage(403, signedIn: true));
});

it('treats a wrong way of asking like a page that does not exist', function () {
    $this->actingAs(User::factory()->create());

    foreach (['/dashboard', '/tidak-ada'] as $url) {
        $this->post($url)->assertNotFound()->assertInertia(isErrorPage(404, signedIn: true));
    }
});

it('keeps details of a failure out of the page', function () {
    config(['app.debug' => false]);

    $this->get('/test/broken')
        ->assertInternalServerError()
        ->assertInertia(isErrorPage(500, signedIn: false))
        ->assertDontSee('secret detail');
});

it('shows developers the details', function () {
    config(['app.debug' => true]);

    $this->get('/test/broken')->assertInternalServerError()->assertSee('secret detail');
});

it('says how long to wait', function () {
    $this->get('/test/busy')
        ->assertTooManyRequests()
        ->assertHeader('Retry-After', 30)
        ->assertInertia(isErrorPage(429, signedIn: false));
});

it('still works when the database is down, so there is no session', function () {
    config([
        'app.debug' => false,
        'database.connections.down' => ['port' => 1] + config('database.connections.pgsql'),
        'session.driver' => 'database',
        'session.connection' => 'down',
    ]);

    $this->get(route('home'))
        ->assertInternalServerError()
        ->assertSee('<html lang="id"', false)
        ->assertInertia(isErrorPage(500, signedIn: false));
});

it('goes back to the form when saving fails, so nothing typed is lost', function (string $url, string $reason) {
    config(['app.debug' => false]);

    foreach (['post', 'put', 'patch', 'delete'] as $method) {
        $this->from(route('login'))
            ->withHeaders(['X-Inertia' => 'true'])
            ->$method($url)
            // Not 302: browsers would send the DELETE again to the page.
            ->assertStatus(303)
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('server')
            ->assertInertiaFlash('toast', [
                'type' => 'error',
                'message' => __('errors.not_saved').' '.__($reason),
            ]);
    }
})->with([
    'a failure' => ['/test/broken', 'errors.500_text'],
    'an expired page' => ['/test/expired', 'errors.419_text'],
    'too many requests' => ['/test/busy', 'errors.429_text'],
]);

it('says on the login page that the last change is not saved', function () {
    $this->withHeaders(['X-Inertia' => 'true']);

    $this->get(route('dashboard'))->assertRedirect(route('login'))->assertInertiaFlashMissing('toast');
    $this->from(route('rooms.index'))
        ->post(route('rooms.store'))
        ->assertRedirect(route('login'))
        ->assertInertiaFlash('toast', [
            'type' => 'error',
            'message' => __('errors.not_saved').' '.__('errors.401_text'),
        ]);
});

it('answers programs with data instead of a page', function () {
    $this->getJson('/tidak-ada')->assertNotFound()->assertJsonStructure(['message']);
});

it('leaves other answers alone', function () {
    // Not signed in, and a form with mistakes: both are exceptions too.
    $this->get(route('dashboard'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->withRole(Role::RoomManager)->create())
        ->from(route('rooms.create'))
        ->post(route('rooms.store'), [])
        ->assertRedirect(route('rooms.create'))
        ->assertSessionHasErrors('code');

    expect(Room::count())->toBe(0);
});
