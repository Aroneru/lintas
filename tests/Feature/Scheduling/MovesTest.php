<?php

use App\Enums\Role;
use App\Gis\Enums\Region;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Models\User;
use App\Scheduling\Models\AuditViolation;
use App\Travel\Models\TravelRoute;
use Database\Factories\Square;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Scheduling\World;

beforeEach(function () {
    $this->world = new World;
    $this->address = "/schedules/{$this->world->schedule->id}/moves";
    $this->scheduler = User::factory()->withRole(Role::Scheduler)->create();
    // Every trip was calculated once, so a page never asks a routing service.
    Http::preventStrayRequests();
});

/**
 * What a scheduler sees on the map of the schedule.
 *
 * @param  array<string, mixed>  $query
 */
function onMovesPage(string $prop, array $query = []): mixed
{
    return test()->actingAs(test()->scheduler)
        ->get(test()->address.'?'.http_build_query($query))->assertOk()->inertiaProps($prop);
}

/** The name of the line between two campuses, or between two zones of one campus. */
function lineBetween(Campus|Zone $one, Campus|Zone $other): string
{
    $letter = $one instanceof Zone ? 'z' : 'c';

    return $letter.min($one->id, $other->id).'-'.$letter.max($one->id, $other->id);
}

/** @return list<string> The groups with a problem on this line. */
function groupsOnLine(string $line): array
{
    return array_map(fn (array $problem): string => $problem['groups'][0][0], onMovesPage('problems.data', ['between' => $line]));
}

it('is only for people who manage schedules', function (Role $role) {
    $this->actingAs(User::factory()->withRole($role)->create())->get($this->address)->assertForbidden();
})->with([Role::Student, Role::Lecturer, Role::DepartmentAdmin, Role::RoomManager, Role::SuperAdmin]);

describe('a line', function () {
    it('gathers all moves between two campuses, whichever way people go', function () {
        ['cilibende' => $cilibende, 'baranangsiang' => $baranangsiang] = get_object_vars($this->world);
        $cilibende->campus->update(['shape' => Square::shape(100, east: 700)]);
        $this->world->move('TPL A', $cilibende, $baranangsiang, '09:50');
        $this->world->move('TPL B', $cilibende, $baranangsiang, '09:45');
        $this->world->move('TPL C', $cilibende, $baranangsiang, '09:58');
        // Nobody has entered how long the way back takes.
        $this->world->move('TPL D', $baranangsiang, $cilibende, '09:58');
        $this->world->check();

        $place = fn (string $name, float $east): array => [
            'name' => $name,
            'short' => $name,
            'at' => [round(Square::point($east)->getLatitude(), 5), round(Square::point($east)->getLongitude(), 5)],
        ];
        expect(onMovesPage('moves'))->toEqual([[
            'key' => lineBetween($cilibende->campus, $baranangsiang->campus),
            'between' => [$place('Cilibende', 700), $place('Baranangsiang', 0)],
            'levels' => ['broken' => 2, 'tight' => 1, 'unknown' => 1],
            'shortfall' => 18,
            'far' => false,
        ]]);
    });

    it('is between two zones for moves inside a campus', function () {
        $fem = $this->world->campus('Dramaga', 'FEM');
        $ccr = Zone::factory()->for($fem->campus)->create(['code' => 'CCR', 'shape' => Square::shape(100, north: 500)]);
        $this->world->move('TPL A', $ccr, $fem, '09:45');
        $this->world->check();

        expect(onMovesPage('moves'))->toHaveCount(1)
            ->and(onMovesPage('moves.0'))->toMatchArray([
                'key' => lineBetween($fem, $ccr),
                'levels' => ['broken' => 0, 'tight' => 0, 'unknown' => 1],
                'shortfall' => null,
            ])
            ->and(array_column(onMovesPage('moves.0.between'), 'name'))->toBe(['Dramaga FEM', 'Dramaga CCR'])
            ->and(array_column(onMovesPage('moves.0.between'), 'short'))->toBe(['FEM', 'CCR'])
            ->and(onMovesPage('moves.0.between.1.at.0'))->toBe(round(Square::point(north: 500)->getLatitude(), 5));
    });

    it('starts and ends at the same place for two rooms of one zone', function () {
        $here = $this->world->cilibende;
        $this->world->move('TPL A', $here, $here, '09:40');
        $this->world->check();

        expect(onMovesPage('moves.0.key'))->toBe(lineBetween($here, $here))
            ->and(array_column(onMovesPage('moves.0.between'), 'name'))->toBe(['Cilibende', 'Cilibende'])
            ->and(onMovesPage('moves.0.shortfall'))->toBe(5);
    });

    it('knows when a place is in another part of the country', function () {
        $sukabumi = $this->world->campus('Sukabumi');
        $sukabumi->campus->update(['region' => Region::Sukabumi]);
        $this->world->move('TPL A', $this->world->cilibende, $sukabumi, '15:00');
        $this->world->check();

        expect(onMovesPage('moves.0'))->toMatchArray([
            'key' => lineBetween($this->world->cilibende->campus, $sukabumi->campus),
            'levels' => ['broken' => 1, 'tight' => 0, 'unknown' => 0],
            'shortfall' => null,
            'far' => true,
        ]);
    });

    it('comes before others that are less bad, have fewer moves, or miss fewer minutes', function () {
        ['cilibende' => $a, 'baranangsiang' => $b] = get_object_vars($this->world);
        [$c, $d, $e] = [$this->world->campus('Dramaga'), $this->world->campus('Gunung Gede'), $this->world->campus('Taman Kencana')];
        $this->world->move('TPL A', $a, $b, '09:50');
        $this->world->check();
        $like = AuditViolation::sole();
        $add = fn (Zone $from, Zone $to, string $level, ?int $shortfall) => $like->replicate()
            ->fill(['from_zone_id' => $from->id, 'to_zone_id' => $to->id, 'level' => $level, 'shortfall' => $shortfall])->save();
        foreach (range(1, 4) as $_) {
            $add($a, $c, 'unknown', null);
            $add($a, $d, 'tight', 2);
        }
        // Three moves, two moves of which one is impossible, and two impossible ones.
        array_map(fn (string $level) => $add($c, $d, $level, 3), ['broken', 'tight', 'tight']);
        array_map(fn (string $level) => $add($b, $c, $level, 30), ['broken', 'tight']);
        array_map(fn (string $level) => $add($b, $d, $level, 4), ['broken', 'broken']);
        $add($a, $e, 'broken', 14);

        expect(array_column(onMovesPage('moves'), 'key'))->toBe([
            lineBetween($c->campus, $d->campus),
            lineBetween($b->campus, $d->campus),
            lineBetween($b->campus, $c->campus),
            lineBetween($a->campus, $e->campus),
            lineBetween($a->campus, $b->campus),
            lineBetween($a->campus, $d->campus),
            lineBetween($a->campus, $c->campus),
        ]);
    });

    it('is never about a problem that has nothing to do with moving', function () {
        $group = $this->world->group();
        $this->world->class(['size' => 41], [$group]);
        $this->world->class([], [$group]);
        $this->world->check();

        expect(AuditViolation::count())->toBeGreaterThan(1)
            ->and(onMovesPage('moves'))->toBe([])
            ->and(onMovesPage('undrawn'))->toBe(0);
    });
});

it('counts moves from or to a building that is in no zone', function () {
    $this->world->move('TPL A', $this->world->cilibende, $this->world->baranangsiang, '09:50');
    $this->world->move('TPL B', $this->world->cilibende, $this->world->baranangsiang, '09:50');
    $this->world->schedule->classes()->latest('id')->firstOrFail()->room->building->update(['zone_id' => null]);
    $this->world->check();

    expect(onMovesPage('undrawn'))->toBe(1)
        ->and(onMovesPage('moves'))->toHaveCount(1)
        ->and(onMovesPage('moves.0.levels.broken'))->toBe(1);
});

describe('a chosen line', function () {
    beforeEach(function () {
        ['cilibende' => $this->a, 'baranangsiang' => $this->b] = get_object_vars($this->world);
        $this->line = lineBetween($this->a->campus, $this->b->campus);
    });

    it('comes with its problems, both ways, the worst first', function () {
        TravelRoute::sole()->replicate()->fill(['from_zone_id' => $this->b->id, 'to_zone_id' => $this->a->id])->save();
        $this->world->move('TEPAT', $this->a, $this->b, '09:58');
        $this->world->move('PULANG', $this->b, $this->a, '09:45');
        $this->world->move('PERGI', $this->a, $this->b, '09:50');
        $this->world->move('TETAP', $this->a, $this->a, '09:40');
        $this->world->check();

        expect(groupsOnLine($this->line))->toBe(['PULANG', 'PERGI', 'TEPAT'])
            ->and(groupsOnLine(lineBetween($this->a, $this->a)))->toBe(['TETAP'])
            ->and(onMovesPage('chosen', ['between' => $this->line]))->toBe($this->line)
            ->and(onMovesPage('problems.data.0', ['between' => $this->line]))
            ->toEqual($this->get("/schedules/{$this->world->schedule->id}")->inertiaProps('problems.data.0'));
    });

    it('is none, if there are no moves on it', function (mixed $between) {
        $this->world->move('TPL A', $this->a, $this->b, '09:50');
        $this->world->check();

        expect(onMovesPage('chosen', ['between' => $between]))->toBeNull()
            ->and(onMovesPage('problems', ['between' => $between]))->toBeNull();
    })->with([
        'nothing' => [''],
        'two places without a problem' => ['c0-c0'],
        'something else' => ['semua'],
        'a campus and a zone' => ['c1-z1'],
        'a number that is too long' => ['c1-c99999999999999999999'],
        'a list' => [['c1-c2']],
    ]);

    it('shows 50 problems at a time', function () {
        $this->world->move('TPL A', $this->a, $this->b, '09:50');
        $this->world->check();
        $like = AuditViolation::sole();
        foreach (range(1, 50) as $_) {
            $like->replicate()->save();
        }

        expect(onMovesPage('problems.data', ['between' => $this->line]))->toHaveCount(50)
            ->and(onMovesPage('problems.total', ['between' => $this->line]))->toBe(51)
            ->and(onMovesPage('problems.next_page_url', ['between' => $this->line]))->toContain("between={$this->line}");
        $this->get("{$this->address}?between={$this->line}&page=3")->assertRedirect("{$this->address}?between={$this->line}&page=2");
    });
});

it('has no lines before the first check', function () {
    Queue::fake();
    $this->world->move('TPL A', $this->world->cilibende, $this->world->baranangsiang, '09:50');
    $this->world->check();

    expect(onMovesPage('audit.status'))->toBe('waiting')
        ->and(onMovesPage('result'))->toBeNull()
        ->and(onMovesPage('moves'))->toBe([])
        ->and(onMovesPage('undrawn'))->toBe(0);
});

it('goes to the list of schedules when someone else just deleted this one', function () {
    $this->world->schedule->delete();

    $this->actingAs($this->scheduler)->get($this->address)->assertRedirect('/schedules')
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Data ini sudah dihapus orang lain.']);
});
