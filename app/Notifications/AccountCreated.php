<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent when a super admin creates an account. The link sets the password, so
 * nobody else ever knows it.
 */
class AccountCreated extends Notification
{
    public function __construct(public readonly string $token) {}

    /**
     * @return list<string>
     */
    public function via(User $user): array
    {
        return ['mail'];
    }

    public function toMail(User $user): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.account.subject'))
            ->markdown('mail.action', [
                'intro' => __('mail.account.intro', ['name' => $user->name]),
                'button' => __('mail.account.button'),
                'url' => route('password.reset', ['token' => $this->token, 'email' => $user->email]),
                'outro' => __('mail.account.outro', ['minutes' => config('auth.passwords.users.expire')]),
            ]);
    }
}
