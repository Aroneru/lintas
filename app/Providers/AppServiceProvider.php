<?php

namespace App\Providers;

use App\Academic\Models\Course;
use App\Academic\Models\Lecturer;
use App\Academic\Models\Room;
use App\Academic\Models\StudentGroup;
use App\Academic\Models\Term;
use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Gis\Models\Gate;
use App\Gis\Models\Zone;
use App\Http\ErrorPage;
use App\Models\User;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use App\Scheduling\Models\ScheduleRules;
use App\Travel\Models\TravelOverride;
use App\Travel\Models\TravelRun;
use App\Travel\Models\TravelSettings;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\DevCommands;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Ssr\SsrRenderFailed;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureModels();
        $this->configureEmails();
        Inertia::handleExceptionsUsing(new ErrorPage);

        // Octane puts itself here, but it only runs in Docker (docs/decisions/0009).
        DevCommands::artisan('serve', 'server');

        // Where Vite's dev server says that it runs, see config/lintas.php.
        Vite::useHotFile(config()->string('lintas.hot_file'));

        // The browser draws the page then, so people only notice that it's slow.
        // The data of the page stays out of the log, it can be personal.
        Event::listen(fn (SsrRenderFailed $failed) => Log::warning('The server could not draw a page.', [
            'page' => $failed->component(),
            'error' => $failed->error,
        ]));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Short names in the database instead of class names, and errors instead
     * of silent mistakes while developing.
     */
    protected function configureModels(): void
    {
        Relation::enforceMorphMap([
            'user' => User::class,
            'campus' => Campus::class,
            'zone' => Zone::class,
            'building' => Building::class,
            'gate' => Gate::class,
            'room' => Room::class,
            'term' => Term::class,
            'course' => Course::class,
            'student_group' => StudentGroup::class,
            'lecturer' => Lecturer::class,
            'schedule' => Schedule::class,
            'class' => ClassSession::class,
            'schedule_rules' => ScheduleRules::class,
            'travel_run' => TravelRun::class,
            'travel_override' => TravelOverride::class,
            'travel_settings' => TravelSettings::class,
        ]);

        Model::shouldBeStrict(! app()->isProduction());
    }

    /**
     * Emails in the person's own language, with the same layout.
     */
    protected function configureEmails(): void
    {
        ResetPassword::toMailUsing(fn (User $user, string $token): MailMessage => (new MailMessage)
            ->subject(__('mail.reset.subject'))
            ->markdown('mail.action', [
                'intro' => __('mail.reset.intro'),
                'button' => __('mail.reset.button'),
                'url' => route('password.reset', ['token' => $token, 'email' => $user->email]),
                'outro' => __('mail.reset.outro', ['minutes' => config('auth.passwords.users.expire')]),
            ]));

        VerifyEmail::toMailUsing(fn (User $user, string $url): MailMessage => (new MailMessage)
            ->subject(__('mail.verify.subject'))
            ->markdown('mail.action', [
                'intro' => __('mail.verify.intro'),
                'button' => __('mail.verify.button'),
                'url' => $url,
                'outro' => __('mail.verify.outro'),
            ]));

        // The link was only sent to this address, so using it proves the address too.
        Event::listen(function (PasswordReset $event): void {
            if ($event->user instanceof User && ! $event->user->hasVerifiedEmail()) {
                $event->user->markEmailAsVerified();
            }
        });
    }
}
