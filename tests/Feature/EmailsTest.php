<?php

use App\Models\User;
use App\Notifications\AccountCreated;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Notification as Message;
use Illuminate\Support\Facades\Notification;

it('writes every email in the language of the account', function (string $locale, Message $message, string $subject) {
    config(['mail.default' => 'array']);
    $user = User::factory()->create(['name' => 'Orang Contoh', 'locale' => $locale]);

    $user->notify($message);

    $email = app('mailer')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    expect($email->getSubject())->toBe($subject)
        ->and($email->getTextBody())->not->toMatch('/mail\.[a-z]+[._]/')
        ->and($email->getTextBody())->toContain(__('app.notice', locale: $locale))
        ->and($email->getHtmlBody())->toContain(config('app.url'));
})->with([
    'account, Indonesian' => ['id', fn () => new AccountCreated('token'), 'Akun Lintas Anda sudah dibuat'],
    'account, English' => ['en', fn () => new AccountCreated('token'), 'Your Lintas account is ready'],
    'reset, Indonesian' => ['id', fn () => new ResetPassword('token'), 'Buat kata sandi baru untuk Lintas'],
    'reset, English' => ['en', fn () => new ResetPassword('token'), 'Create a new password for Lintas'],
    'verify, Indonesian' => ['id', fn () => new VerifyEmail, 'Verifikasi email Anda untuk Lintas'],
    'verify, English' => ['en', fn () => new VerifyEmail, 'Verify your email for Lintas'],
]);

it('does not tell whether an email has an account', function () {
    Notification::fake();
    $user = User::factory()->create();

    $known = $this->post('/forgot-password', ['email' => $user->email]);
    $unknown = $this->post('/forgot-password', ['email' => 'tidak-ada@example.test']);
    $again = $this->post('/forgot-password', ['email' => $user->email]);

    foreach ([$known, $unknown, $again] as $response) {
        $response->assertSessionHasNoErrors()->assertSessionHas('status', __('passwords.sent'));
    }
    Notification::assertSentToTimes($user, ResetPassword::class, 1);
});
