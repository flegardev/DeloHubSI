<?php

namespace App\Providers;

use App\Contracts\AmqpPublisherClient;
use App\Contracts\DomainEventPublisher;
use App\Contracts\JobSearchIndex;
use App\Contracts\MalwareScanner;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\Resume;
use App\Observers\CompanyInvitationObserver;
use App\Observers\CompanyObserver;
use App\Observers\JobApplicationObserver;
use App\Observers\JobObserver;
use App\Policies\CompanyPolicy;
use App\Policies\JobApplicationPolicy;
use App\Policies\JobPolicy;
use App\Policies\ResumePolicy;
use App\Services\ClamAvMalwareScanner;
use App\Services\DomainEvents\PhpAmqpLibPublisherClient;
use App\Services\DomainEvents\RabbitMqDomainEventPublisher;
use App\Services\Search\ElasticsearchJobSearchIndex;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(AmqpPublisherClient::class, PhpAmqpLibPublisherClient::class);
        $this->app->singleton(DomainEventPublisher::class, RabbitMqDomainEventPublisher::class);
        $this->app->singleton(JobSearchIndex::class, ElasticsearchJobSearchIndex::class);
        $this->app->singleton(MalwareScanner::class, ClamAvMalwareScanner::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Company::class, CompanyPolicy::class);
        Gate::policy(Job::class, JobPolicy::class);
        Gate::policy(JobApplication::class, JobApplicationPolicy::class);
        Gate::policy(Resume::class, ResumePolicy::class);

        Job::observe(JobObserver::class);
        JobApplication::observe(JobApplicationObserver::class);
        Company::observe(CompanyObserver::class);
        CompanyInvitation::observe(CompanyInvitationObserver::class);

        RateLimiter::for('public-job-search', fn (Request $request): Limit => Limit::perMinute(60)
            ->by($this->ipKey($request)));

        RateLimiter::for('resume-upload', fn (Request $request): array => [
            Limit::perMinute(5)->by($this->userKey($request)),
            Limit::perMinute(20)->by($this->ipKey($request)),
        ]);
        RateLimiter::for('resume-download', fn (Request $request): array => [
            Limit::perMinute(30)->by($this->userKey($request)),
            Limit::perMinute(90)->by($this->ipKey($request)),
        ]);
        RateLimiter::for('application-write', fn (Request $request): array => [
            Limit::perMinute(20)->by($this->userKey($request)),
            Limit::perMinute(60)->by($this->ipKey($request)),
        ]);
        RateLimiter::for('employer-write', fn (Request $request): array => [
            Limit::perMinute(60)->by($this->userKey($request)),
            Limit::perMinute(180)->by($this->ipKey($request)),
        ]);
        RateLimiter::for('application-note', fn (Request $request): array => [
            Limit::perMinute(30)->by($this->userKey($request)),
            Limit::perMinute(90)->by($this->ipKey($request)),
        ]);
        RateLimiter::for('company-team-read', fn (Request $request): array => [
            Limit::perMinute(60)->by($this->userKey($request)),
            Limit::perMinute(180)->by($this->ipKey($request)),
        ]);
        RateLimiter::for('company-invitation-create', fn (Request $request): array => [
            Limit::perMinute(5)->by($this->userKey($request)),
            Limit::perMinute(20)->by($this->ipKey($request)),
        ]);
        RateLimiter::for('company-invitation-revoke', fn (Request $request): array => [
            Limit::perMinute(30)->by($this->userKey($request)),
            Limit::perMinute(90)->by($this->ipKey($request)),
        ]);
        RateLimiter::for('company-invitation-accept', fn (Request $request): array => [
            Limit::perMinute(10)->by($this->userKey($request)),
            Limit::perMinute(30)->by($this->ipKey($request)),
        ]);
        RateLimiter::for('privacy-action', fn (Request $request): array => [
            Limit::perHour(5)->by($this->userKey($request)),
            Limit::perHour(20)->by($this->ipKey($request)),
        ]);
        RateLimiter::for('privacy-erasure', fn (Request $request): array => [
            Limit::perDay(2)->by($this->userKey($request)),
            Limit::perDay(5)->by($this->ipKey($request)),
        ]);
    }

    private function userKey(Request $request): string
    {
        return 'user:'.($request->user()?->getAuthIdentifier() ?? 'guest');
    }

    private function ipKey(Request $request): string
    {
        return 'ip:'.$request->ip();
    }
}
