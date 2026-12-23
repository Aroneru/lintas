<?php

use App\ChangeLog\ChangeLog;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

it('writes one entry with only what became different', function () {
    $user = User::factory()->withRole(Role::Student)->create();

    ChangeLog::record($user, fn () => $user->syncRoles(Role::Student, Role::Scheduler));

    expect(Activity::sole())
        ->event->toBe('updated')
        ->attribute_changes->toArray()->toBe([
            'old' => ['roles' => ['student']],
            'attributes' => ['roles' => ['scheduler', 'student']],
        ]);
});

it('writes nothing when nothing changed', function () {
    $user = User::factory()->withRole(Role::Student)->create();

    ChangeLog::record($user, fn () => $user->syncRoles(Role::Student));

    expect(Activity::count())->toBe(0);
});

it('keeps the change and the entry together, so neither exists without the other', function () {
    $user = User::factory()->withRole(Role::Student)->create();

    expect(fn () => ChangeLog::record($user, function () use ($user) {
        $user->syncRoles(Role::Scheduler);
        throw new RuntimeException('something failed halfway');
    }))->toThrow(RuntimeException::class);

    expect($user->fresh()->hasExactRoles(Role::Student))->toBeTrue()
        ->and(Activity::count())->toBe(0)
        ->and(DB::transactionLevel())->toBe(1);
});

it('removes entries after two years', function () {
    $user = User::factory()->withRole(Role::Student)->create();
    ChangeLog::record($user, fn () => $user->syncRoles(Role::Lecturer));
    Activity::query()->update(['created_at' => now()->subYears(2)->subDays(2)]);
    ChangeLog::record($user, fn () => $user->syncRoles(Role::Student));

    $this->artisan('activitylog:clean', ['--force' => true])->assertSuccessful();

    expect(Activity::count())->toBe(1);
});

it('does that every day', function () {
    $jobs = collect(app(Schedule::class)->events())
        ->mapWithKeys(fn (Event $job): array => [$job->getSummaryForDisplay() => $job->expression]);

    expect($jobs->first(fn (string $when, string $job): bool => str_contains($job, 'activitylog:clean')))->toBe('0 0 * * *')
        ->and($jobs['forget-old-room-files'])->toBe('0 * * * *');
});
