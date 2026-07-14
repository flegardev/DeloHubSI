<?php

namespace App\Notifications;

use App\Models\JobAlert;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class JobAlertMatchesNotification extends Notification
{
    use Queueable;

    /**
     * @param  list<array{id: int, slug: string, title: string, company: string, location: string, url: string}>  $jobs
     */
    public function __construct(
        private readonly JobAlert $alert,
        private readonly array $jobs,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->jobs);
        $mail = (new MailMessage)
            ->subject('Nova delovna mesta na DeloHub SI')
            ->greeting('Pozdravljeni!')
            ->line($this->message($count));

        foreach ($this->jobs as $job) {
            $mail->line("{$job['title']} — {$job['company']} ({$job['location']})");
        }

        if ($this->jobs !== []) {
            $mail->action(
                'Oglejte si delovna mesta',
                rtrim((string) config('app.url'), '/').$this->jobs[0]['url'],
            );
        }

        return $mail
            ->line('Opozorilo lahko kadar koli izklopite v svojem kandidatnem profilu.')
            ->salutation('Ekipa DeloHub SI');
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $count = count($this->jobs);

        return [
            'kind' => 'job_alert_matches',
            'type' => 'job_alert_matches',
            'title' => 'Nova delovna mesta',
            'message' => $this->message($count),
            'job_alert_id' => $this->alert->id,
            'alert_name' => $this->alert->name,
            'match_count' => $count,
            'matched_count' => $count,
            'jobs' => $this->jobs,
        ];
    }

    private function message(int $count): string
    {
        if ($count === 1) {
            return "Za opozorilo »{$this->alert->name}« smo našli eno novo delovno mesto.";
        }

        return "Za opozorilo »{$this->alert->name}« smo našli {$count} novih delovnih mest.";
    }
}
