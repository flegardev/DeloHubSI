<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApplicationMessageNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        private readonly int $applicationId,
        private readonly string $jobTitle,
        private readonly string $senderName,
        private readonly string $destinationPath,
    ) {
        $this->onQueue('notifications')->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Novo sporočilo o prijavi: {$this->jobTitle}")
            ->greeting('Pozdravljeni!')
            ->line("{$this->senderName} vam je poslal novo sporočilo o prijavi za delovno mesto {$this->jobTitle}.")
            ->action(
                'Odprite prijavo',
                rtrim((string) config('invitations.frontend_url'), '/').$this->destinationPath,
            )
            ->line('Vsebino sporočila zaradi zasebnosti preberite v varnem delu platforme.')
            ->salutation('Ekipa DeloHub SI');
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => 'application_message',
            'type' => 'application_message',
            'title' => 'Novo sporočilo o prijavi',
            'message' => "Novo sporočilo za {$this->jobTitle}.",
            'application_id' => $this->applicationId,
        ];
    }
}
