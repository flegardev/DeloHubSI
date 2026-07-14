<?php

namespace Tests\Feature;

use App\Contracts\AmqpPublisherClient;
use App\Contracts\DomainEventPublisher;
use App\Enums\ApplicationStatus;
use App\Enums\CandidateProfileType;
use App\Enums\CompanyVerificationStatus;
use App\Enums\JobModerationStatus;
use App\Enums\JobStatus;
use App\Enums\JobType;
use App\Enums\Workplace;
use App\Models\CandidateProfile;
use App\Models\Category;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\DomainOutboxEvent;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\Location;
use App\Models\Resume;
use App\Models\User;
use App\Services\DomainEvents\DomainEventRecorder;
use App\Services\DomainEvents\RabbitMqDomainEventPublisher;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class DomainEventOutboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('search.enabled', false);
        $this->seed(ReferenceDataSeeder::class);
    }

    public function test_domain_observers_write_non_pii_lifecycle_events(): void
    {
        $employer = User::factory()->create();
        $candidate = User::factory()->create();
        $company = Company::query()->create([
            'name' => 'Outbox Test Company',
            'slug' => 'outbox-test-company',
            'verification_status' => CompanyVerificationStatus::Pending,
        ]);
        $job = Job::query()->create([
            'company_id' => $company->id,
            'category_id' => Category::query()->value('id'),
            'location_id' => Location::query()->value('id'),
            'created_by' => $employer->id,
            'type' => JobType::Career,
            'status' => JobStatus::Draft,
            'moderation_status' => JobModerationStatus::Pending,
            'workplace' => Workplace::Hybrid,
            'slug' => 'outbox-test-job',
            'title' => 'Backend developer',
            'description' => 'A sufficiently complete public job description for the domain event test.',
            'expires_at' => today()->addMonth(),
        ]);
        $job->update(['status' => JobStatus::Published, 'published_at' => now()]);
        $company->update([
            'verification_status' => CompanyVerificationStatus::Verified,
            'verified_at' => now(),
        ]);

        $profile = CandidateProfile::query()->create([
            'user_id' => $candidate->id,
            'profile_type' => CandidateProfileType::Career,
        ]);
        $resume = Resume::query()->create([
            'candidate_profile_id' => $profile->id,
            'display_name' => 'CV',
            'original_filename' => 'candidate.pdf',
            'disk' => 'local',
            'path' => 'tests/candidate.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 100,
            'sha256' => str_repeat('a', 64),
            'is_default' => true,
            'scan_status' => 'clean',
            'scanned_at' => now(),
        ]);
        $application = JobApplication::query()->create([
            'candidate_profile_id' => $profile->id,
            'job_id' => $job->id,
            'resume_id' => $resume->id,
            'status' => ApplicationStatus::Submitted,
            'cover_message' => 'Private application text that must never enter the event.',
            'submitted_at' => now(),
        ]);
        $application->update(['status' => ApplicationStatus::Reviewing]);

        $invitation = CompanyInvitation::query()->create([
            'company_id' => $company->id,
            'invited_by' => $employer->id,
            'email' => $candidate->email,
            'role' => CompanyInvitation::ROLE_MANAGER,
            'token_hash' => hash('sha256', 'outbox-invitation-token'),
            'active_key' => CompanyInvitation::activeKey($company->id, $candidate->email),
            'expires_at' => now()->addDay(),
        ]);
        $invitation->update([
            'accepted_by' => $candidate->id,
            'accepted_at' => now(),
            'active_key' => null,
        ]);

        $types = DomainOutboxEvent::query()->pluck('event_type');
        $this->assertContains('job.lifecycle.changed', $types);
        $this->assertContains('job.publication.changed', $types);
        $this->assertContains('company.verification.changed', $types);
        $this->assertContains('application.submitted', $types);
        $this->assertContains('application.status.changed', $types);
        $this->assertContains('company.invitation.accepted', $types);

        foreach (DomainOutboxEvent::query()->get() as $event) {
            $keys = $this->recursiveKeys($event->payload);
            $this->assertSame(0, preg_match(
                '/email|name|phone|address|message|note|description|token|password|filename|resume/i',
                implode(' ', $keys),
            ));
        }
    }

    public function test_outbox_write_rolls_back_with_domain_transaction_and_rejects_pii_keys(): void
    {
        try {
            DB::transaction(function (): void {
                app(DomainEventRecorder::class)->record('test.rollback', 'test', 1, ['test_id' => 1]);
                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('rollback', $exception->getMessage());
        }

        $this->assertDatabaseMissing('domain_outbox_events', ['event_type' => 'test.rollback']);

        $this->expectException(InvalidArgumentException::class);
        app(DomainEventRecorder::class)->record('test.pii', 'test', 1, [
            'candidate_email' => 'private@example.test',
        ]);
    }

    public function test_publish_command_is_idempotent_and_records_confirmed_delivery(): void
    {
        $event = $this->event();
        $publisher = new RecordingDomainEventPublisher;
        $this->app->instance(DomainEventPublisher::class, $publisher);

        $this->artisan('outbox:publish')->assertSuccessful();
        $this->artisan('outbox:publish')->assertSuccessful();

        $this->assertSame([$event->id], $publisher->eventIds);
        $event->refresh();
        $this->assertNotNull($event->published_at);
        $this->assertSame(0, $event->attempts);
    }

    public function test_publish_failure_is_released_with_bounded_backoff_without_leaking_error_text(): void
    {
        config()->set('logging.default', 'null');
        $event = $this->event();
        $this->app->instance(DomainEventPublisher::class, new FailingDomainEventPublisher);

        $this->artisan('outbox:publish')->assertFailed();

        $event->refresh();
        $this->assertNull($event->published_at);
        $this->assertNull($event->reserved_at);
        $this->assertSame(1, $event->attempts);
        $this->assertSame('RuntimeException', $event->last_error);
        $this->assertTrue($event->available_at->isFuture());
    }

    public function test_rabbit_publisher_uses_stable_envelope_and_persistent_confirmable_message(): void
    {
        config()->set('rabbitmq.exchange', 'delo_hub.domain');
        $event = $this->event();
        $client = new RecordingAmqpPublisherClient;

        (new RabbitMqDomainEventPublisher($client))->publish($event);

        $this->assertSame('delo_hub.domain', $client->exchange);
        $this->assertSame($event->event_type, $client->routingKey);
        $this->assertSame(2, $client->properties['delivery_mode']);
        $this->assertSame($event->id, $client->properties['message_id']);
        $this->assertSame([
            'id' => $event->id,
            'type' => $event->event_type,
            'aggregate' => ['type' => 'job', 'id' => 42],
            'occurred_at' => $event->occurred_at->toIso8601String(),
            'payload' => ['job_id' => 42, 'to_status' => 'published'],
        ], json_decode($client->body, true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_prune_command_only_removes_confirmed_events_outside_retention(): void
    {
        $old = $this->event();
        $old->forceFill(['published_at' => now()->subDays(31)])->save();
        $recent = $this->event();
        $recent->forceFill(['published_at' => now()->subDays(5)])->save();
        $pending = $this->event();
        $pending->forceFill(['occurred_at' => now()->subDays(60)])->save();

        $this->artisan('outbox:prune --days=30')->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
        $this->assertModelExists($pending);
    }

    private function event(): DomainOutboxEvent
    {
        return DomainOutboxEvent::query()->create([
            'id' => (string) Str::uuid(),
            'event_type' => 'job.lifecycle.changed',
            'aggregate_type' => 'job',
            'aggregate_id' => 42,
            'payload' => ['job_id' => 42, 'to_status' => 'published'],
            'occurred_at' => now(),
            'available_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    private function recursiveKeys(array $payload): array
    {
        $keys = [];

        foreach ($payload as $key => $value) {
            $keys[] = $key;

            if (is_array($value)) {
                $keys = [...$keys, ...$this->recursiveKeys($value)];
            }
        }

        return $keys;
    }
}

final class RecordingDomainEventPublisher implements DomainEventPublisher
{
    /** @var list<string> */
    public array $eventIds = [];

    public function publish(DomainOutboxEvent $event): void
    {
        $this->eventIds[] = $event->id;
    }
}

final class FailingDomainEventPublisher implements DomainEventPublisher
{
    public function publish(DomainOutboxEvent $event): void
    {
        throw new RuntimeException('secret broker details must not be persisted');
    }
}

final class RecordingAmqpPublisherClient implements AmqpPublisherClient
{
    public string $exchange = '';

    public string $routingKey = '';

    public string $body = '';

    /** @var array<string, bool|int|string> */
    public array $properties = [];

    public function publishConfirmed(
        string $exchange,
        string $routingKey,
        string $body,
        array $properties,
    ): void {
        $this->exchange = $exchange;
        $this->routingKey = $routingKey;
        $this->body = $body;
        $this->properties = $properties;
    }
}
