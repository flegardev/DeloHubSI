<?php

namespace App\Console\Commands;

use App\Contracts\DomainEventPublisher;
use App\Models\DomainOutboxEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class PublishDomainOutbox extends Command
{
    protected $signature = 'outbox:publish {--limit=}';

    protected $description = 'Publish pending transactional domain events to RabbitMQ';

    public function handle(DomainEventPublisher $publisher): int
    {
        $limit = $this->limit();
        $published = 0;
        $failed = 0;

        while (($published + $failed) < $limit) {
            $event = $this->reserveNext();

            if ($event === null) {
                break;
            }

            try {
                $publisher->publish($event);
                DomainOutboxEvent::query()
                    ->whereKey($event->id)
                    ->whereNull('published_at')
                    ->update([
                        'published_at' => now(),
                        'reserved_at' => null,
                        'last_error' => null,
                        'updated_at' => now(),
                    ]);
                $published++;
            } catch (Throwable $exception) {
                $attempts = $event->attempts + 1;
                $maximumBackoff = max(5, (int) config('outbox.max_backoff_seconds', 300));
                $backoff = min($maximumBackoff, 5 * (2 ** min($attempts - 1, 6)));
                DomainOutboxEvent::query()
                    ->whereKey($event->id)
                    ->whereNull('published_at')
                    ->update([
                        'attempts' => $attempts,
                        'available_at' => now()->addSeconds($backoff),
                        'reserved_at' => null,
                        'last_error' => class_basename($exception),
                        'updated_at' => now(),
                    ]);
                report($exception);
                $failed++;

                // A broker/connection failure is normally shared by the batch; avoid hammering it.
                break;
            }
        }

        $this->info("Published {$published} domain event(s); {$failed} failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function limit(): int
    {
        $value = $this->option('limit');
        $limit = $value === null ? (int) config('outbox.batch_size', 100) : filter_var($value, FILTER_VALIDATE_INT);

        if (! is_int($limit) || $limit < 1 || $limit > 500) {
            $this->fail('The --limit option must be an integer between 1 and 500.');
        }

        return $limit;
    }

    private function reserveNext(): ?DomainOutboxEvent
    {
        return DB::transaction(function (): ?DomainOutboxEvent {
            $staleBefore = now()->subSeconds(max(
                30,
                (int) config('outbox.stale_reservation_seconds', 300),
            ));
            $event = DomainOutboxEvent::query()
                ->whereNull('published_at')
                ->where('available_at', '<=', now())
                ->where(function ($query) use ($staleBefore): void {
                    $query->whereNull('reserved_at')->orWhere('reserved_at', '<=', $staleBefore);
                })
                ->orderBy('occurred_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($event === null) {
                return null;
            }

            $event->forceFill(['reserved_at' => now()])->save();

            return $event;
        });
    }
}
