<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends ResetPassword implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(string $token)
    {
        parent::__construct($token);

        $this->onQueue('notifications')->afterCommit();
    }

    public function toMail($notifiable): MailMessage
    {
        $fragment = http_build_query(
            [
                'token' => $this->token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ],
            '',
            '&',
            PHP_QUERY_RFC3986,
        );
        $frontendUrl = rtrim((string) config('invitations.frontend_url'), '/')
            .'/reset-password#'.$fragment;

        return $this->buildMailMessage($frontendUrl);
    }
}
