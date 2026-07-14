<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class VerifyEmailNotification extends VerifyEmail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct()
    {
        $this->onQueue('notifications')->afterCommit();
    }

    public function toMail($notifiable): MailMessage
    {
        $verificationUrl = $this->verificationUrl($notifiable);
        $frontendUrl = rtrim((string) config('invitations.frontend_url'), '/')
            .'/verify-email?'
            .http_build_query(
                ['verification_url' => $verificationUrl],
                '',
                '&',
                PHP_QUERY_RFC3986,
            );

        return $this->buildMailMessage($frontendUrl);
    }
}
