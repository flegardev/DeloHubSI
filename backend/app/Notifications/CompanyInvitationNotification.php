<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CompanyInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    private readonly string $acceptanceUrl;

    public function __construct(
        private readonly string $companyName,
        private readonly string $inviterName,
        string $token,
        private readonly string $expiresAt,
    ) {
        $this->acceptanceUrl = rtrim((string) config('invitations.frontend_url'), '/')
            .'/company-invitation#token='.rawurlencode($token);
        $this->onQueue('notifications')->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Povabilo v ekipo {$this->companyName}")
            ->greeting('Pozdravljeni!')
            ->line("{$this->inviterName} vas vabi, da se kot upravljavec pridružite ekipi {$this->companyName} na DeloHub SI.")
            ->line("Povabilo je veljavno do {$this->expiresAt}.")
            ->action('Preglejte povabilo', $this->acceptanceUrl)
            ->line('Povabilo sprejmite samo, če prepoznate podjetje in pošiljatelja.')
            ->salutation('Ekipa DeloHub SI');
    }
}
