<?php

namespace App\Notifications;

use App\Enums\ApplicationStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApplicationStatusChangedNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        private readonly int $applicationId,
        private readonly int $jobId,
        private readonly string $jobTitle,
        private readonly ApplicationStatus $status,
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
            ->subject("Posodobitev prijave: {$this->jobTitle}")
            ->greeting('Pozdravljeni!')
            ->line("Status vaše prijave za {$this->jobTitle} je bil posodobljen: {$this->status->value}.")
            ->action(
                'Preglejte prijavo',
                rtrim((string) config('invitations.frontend_url'), '/').'/candidate',
            )
            ->line('Prijavo in njeno celotno zgodovino lahko varno pregledate v kandidatnem profilu.')
            ->salutation('Ekipa DeloHub SI');
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => 'application_status_changed',
            'type' => 'application_status_changed',
            'title' => 'Status prijave je posodobljen',
            'message' => "Status prijave za {$this->jobTitle}: {$this->status->value}.",
            'application_id' => $this->applicationId,
            'job_id' => $this->jobId,
            'status' => $this->status->value,
        ];
    }
}
