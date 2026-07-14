<?php

namespace Database\Seeders;

use App\Enums\AlertFrequency;
use App\Enums\ApplicationStatus;
use App\Enums\CandidateProfileType;
use App\Enums\CompanyVerificationStatus;
use App\Enums\JobModerationStatus;
use App\Enums\JobStatus;
use App\Enums\JobType;
use App\Enums\RoleName;
use App\Enums\Workplace;
use App\Models\AbuseReport;
use App\Models\CandidateProfile;
use App\Models\Category;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Job;
use App\Models\JobAlert;
use App\Models\JobApplication;
use App\Models\JobDailyMetric;
use App\Models\Location;
use App\Models\Resume;
use App\Models\Role;
use App\Models\SavedJob;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DemoJobBoardSeeder extends Seeder
{
    private const DEMO_PASSWORD = 'DemoPass123!';

    public function run(): void
    {
        if (! app()->isLocal()) {
            $this->command?->warn('Demo job-board data is only available in the local environment.');

            return;
        }

        $this->call([RoleAndPermissionSeeder::class, ReferenceDataSeeder::class]);

        DB::transaction(function (): void {
            $candidateRole = Role::query()->where('name', RoleName::Candidate->value)->firstOrFail();
            $candidate = $this->demoUser(
                'candidate@demo.delohub.si',
                'Luka Novak (demo)',
                $candidateRole->id,
            );
            $candidateLocation = Location::query()->where('slug', 'ljubljana')->firstOrFail();
            $candidateProfile = CandidateProfile::query()->updateOrCreate(
                ['user_id' => $candidate->id],
                [
                    'location_id' => $candidateLocation->id,
                    'profile_type' => CandidateProfileType::Both,
                    'headline' => 'Mladi spletni razvijalec',
                    'bio' => 'Demo profil kandidata za preizkus kandidatnega dela platforme DeloHub SI.',
                    'phone' => '+386 40 000 000',
                ],
            );
            $studentStatusValidUntil = $candidateProfile->studentProfile()->value('student_status_valid_until')
                ?? today()->addYear();
            $candidateProfile->studentProfile()->updateOrCreate([], [
                'school_name' => 'Univerza v Ljubljani',
                'study_program' => 'Računalništvo in informatika',
                'student_status_valid_until' => $studentStatusValidUntil,
            ]);
            $candidateProfile->careerProfile()->updateOrCreate([], [
                'current_title' => 'Junior spletni razvijalec',
                'years_experience' => 1,
                'education_level' => 'Dodiplomski študij v teku',
                'desired_workplace' => Workplace::Hybrid,
            ]);

            $adminRole = Role::query()->where('name', RoleName::Admin->value)->firstOrFail();
            $admin = $this->demoUser(
                'admin@demo.delohub.si',
                'Nina Kranjc (demo skrbnica)',
                $adminRole->id,
            );

            $role = Role::query()->where('name', RoleName::Employer->value)->firstOrFail();
            $employer = $this->demoUser(
                'employer@demo.delohub.si',
                'Maja Kovač (demo)',
                $role->id,
            );

            $companies = collect([
                [
                    'slug' => 'alpska-koda',
                    'name' => 'Alpska Koda d.o.o.',
                    'registration_number' => 'DEMO-SI-0001',
                    'description' => 'Fiktivni slovenski razvojni studio za predstavitev platforme DeloHub SI.',
                    'website_url' => 'https://example.com/alpska-koda',
                ],
                [
                    'slug' => 'zelena-pot-labs',
                    'name' => 'Zelena Pot Labs d.o.o.',
                    'registration_number' => 'DEMO-SI-0002',
                    'description' => 'Fiktivno podjetje, ki razvija digitalne rešitve za trajnostno mobilnost.',
                    'website_url' => 'https://example.com/zelena-pot',
                ],
            ])->mapWithKeys(function (array $attributes) use ($admin, $employer): array {
                $verifiedAt = Company::query()
                    ->where('slug', $attributes['slug'])
                    ->value('verified_at') ?? now();
                $company = Company::query()->updateOrCreate(
                    ['slug' => $attributes['slug']],
                    [
                        ...$attributes,
                        'verification_status' => CompanyVerificationStatus::Verified,
                        'verified_at' => $verifiedAt,
                    ],
                );

                CompanyMember::query()->updateOrCreate(
                    ['company_id' => $company->id, 'user_id' => $employer->id],
                    ['role' => 'owner'],
                );

                $verification = $company->latestVerification()->first()
                    ?? $company->verifications()->make();
                $verification->forceFill([
                    'submitted_by' => $employer->id,
                    'reviewed_by' => $admin->id,
                    'status' => CompanyVerificationStatus::Verified,
                    'submission_note' => null,
                    'review_note' => 'Potrjeno za lokalni predstavitveni nabor.',
                    'submitted_at' => $verification->submitted_at ?? $company->created_at ?? now(),
                    'reviewed_at' => $verification->reviewed_at ?? $company->verified_at ?? now(),
                ])->save();

                return [$company->slug => $company];
            });

            $jobs = $this->jobs();

            foreach ($jobs as $definition) {
                $company = $companies->get($definition['company']);
                $category = Category::query()->where('slug', $definition['category'])->firstOrFail();
                $location = Location::query()->where('slug', $definition['location'])->firstOrFail();
                $skillIds = Skill::query()->whereIn('slug', $definition['skills'])->pluck('id');
                $existingJob = Job::withTrashed()
                    ->where('slug', $definition['slug'])
                    ->first();
                $publishedAt = $existingJob?->published_at
                    ?? now()->subDays($definition['published_days_ago']);
                $publiclyAvailableAt = $existingJob?->publicly_available_at ?? $publishedAt;
                $moderatedAt = $existingJob?->moderated_at ?? now();
                $expiresAt = $existingJob?->expires_at ?? today()->addDays(60);

                $job = Job::withTrashed()->updateOrCreate(
                    ['slug' => $definition['slug']],
                    [
                        'company_id' => $company->id,
                        'category_id' => $category->id,
                        'location_id' => $location->id,
                        'created_by' => $employer->id,
                        'type' => $definition['type'],
                        'status' => JobStatus::Published,
                        'moderation_status' => JobModerationStatus::Approved,
                        'moderated_by' => $admin->id,
                        'moderated_at' => $moderatedAt,
                        'moderation_note' => null,
                        'workplace' => $definition['workplace'],
                        'title' => $definition['title'],
                        'description' => $definition['description'],
                        'featured' => $definition['featured'],
                        'published_at' => $publishedAt,
                        'publicly_available_at' => $publiclyAvailableAt,
                        'expires_at' => $expiresAt,
                    ],
                );

                if ($job->trashed()) {
                    $job->restore();
                }

                if ($job->type === JobType::Student) {
                    $job->studentDetails()->updateOrCreate([], $definition['details']);
                    $job->careerDetails()->delete();
                } else {
                    $job->careerDetails()->updateOrCreate([], $definition['details']);
                    $job->studentDetails()->delete();
                }

                $job->skills()->sync($skillIds);
            }

            $savedDemoJob = Job::query()->where('slug', 'backend-php-razvijalec')->firstOrFail();
            SavedJob::query()->firstOrCreate([
                'user_id' => $candidate->id,
                'job_id' => $savedDemoJob->id,
            ]);

            JobAlert::query()->firstOrCreate(
                [
                    'user_id' => $candidate->id,
                    'name' => 'Demo: Laravel v Ljubljani',
                ],
                [
                    'keywords' => 'Laravel',
                    'job_type' => JobType::Career,
                    'workplace' => Workplace::Hybrid,
                    'category_id' => Category::query()
                        ->where('slug', 'informacijska-tehnologija')
                        ->value('id'),
                    'location_id' => $candidateLocation->id,
                    'frequency' => AlertFrequency::Daily,
                    'is_active' => true,
                    'last_checked_at' => now(),
                    'next_run_at' => now()->addDay(),
                    'last_match_count' => 0,
                ],
            );

            $candidate->policyAcceptances()->firstOrCreate(
                ['policy' => 'terms', 'version' => config('privacy.terms_version')],
                ['accepted_at' => now()],
            );
            $candidate->policyAcceptances()->firstOrCreate(
                ['policy' => 'privacy', 'version' => config('privacy.privacy_version')],
                ['accepted_at' => now()],
            );

            $resumeDisk = (string) config('resumes.disk', 'local');
            $resumePath = "demo/resumes/{$candidateProfile->id}/luka-novak.pdf";
            $resumeBytes = "%PDF-1.4\n% DeloHub SI synthetic demo resume\n";
            $resumeStorage = Storage::disk($resumeDisk);

            if (! $resumeStorage->exists($resumePath) || $resumeStorage->get($resumePath) !== $resumeBytes) {
                $resumeStorage->put($resumePath, $resumeBytes);
            }

            $existingResume = Resume::withTrashed()
                ->where('candidate_profile_id', $candidateProfile->id)
                ->where('display_name', 'Demo življenjepis')
                ->first();
            $resume = Resume::withTrashed()->updateOrCreate(
                [
                    'candidate_profile_id' => $candidateProfile->id,
                    'display_name' => 'Demo življenjepis',
                ],
                [
                    'original_filename' => 'luka-novak-demo.pdf',
                    'disk' => $resumeDisk,
                    'path' => $resumePath,
                    'mime_type' => 'application/pdf',
                    'size_bytes' => strlen($resumeBytes),
                    'sha256' => hash('sha256', $resumeBytes),
                    'is_default' => true,
                    'scan_status' => 'clean',
                    'scan_attempts' => 1,
                    'quarantined_at' => null,
                    'scanned_at' => $existingResume?->scanned_at ?? now(),
                    'scan_engine' => 'trusted-demo-seed',
                    'malware_signature' => null,
                    'scan_error' => null,
                    'deleted_at' => null,
                ],
            );

            if ($resume->trashed()) {
                $resume->restore();
            }

            $existingApplication = JobApplication::query()
                ->where('candidate_profile_id', $candidateProfile->id)
                ->where('job_id', $savedDemoJob->id)
                ->first();
            $application = JobApplication::query()->updateOrCreate(
                [
                    'candidate_profile_id' => $candidateProfile->id,
                    'job_id' => $savedDemoJob->id,
                ],
                [
                    'resume_id' => $resume->id,
                    'status' => ApplicationStatus::Reviewing,
                    'cover_message' => 'Pozdravljeni, zanima me delo v vaši razvojni ekipi.',
                    'submitted_at' => $existingApplication?->submitted_at ?? now()->subDays(2),
                ],
            );
            $application->statusHistory()->firstOrCreate(
                ['to_status' => ApplicationStatus::Submitted],
                [
                    'changed_by' => $candidate->id,
                    'from_status' => null,
                    'created_at' => now()->subDays(2),
                ],
            );
            $application->statusHistory()->firstOrCreate(
                ['to_status' => ApplicationStatus::Reviewing],
                [
                    'changed_by' => $employer->id,
                    'from_status' => ApplicationStatus::Submitted,
                    'created_at' => now()->subDay(),
                ],
            );
            $application->messages()->firstOrCreate(
                ['sender_id' => $employer->id, 'body' => 'Hvala za prijavo. Ali ste na voljo za kratek uvodni pogovor?'],
                ['created_at' => now()->subHours(20), 'updated_at' => now()->subHours(20)],
            );
            $application->messages()->firstOrCreate(
                ['sender_id' => $candidate->id, 'body' => 'Seveda, na voljo sem jutri po 14. uri.'],
                ['read_at' => now()->subHours(17), 'created_at' => now()->subHours(18), 'updated_at' => now()->subHours(18)],
            );

            foreach ([
                ['date' => today()->subDays(2), 'views' => 31, 'applications' => 1],
                ['date' => today()->subDay(), 'views' => 24, 'applications' => 0],
                ['date' => today(), 'views' => 18, 'applications' => 0],
            ] as $metric) {
                JobDailyMetric::query()->updateOrCreate(
                    ['job_id' => $savedDemoJob->id, 'metric_date' => $metric['date']],
                    ['views' => $metric['views'], 'applications' => $metric['applications']],
                );
            }

            AbuseReport::query()->firstOrCreate(
                ['active_key' => "{$candidate->id}:job:{$savedDemoJob->id}:other:demo"],
                [
                    'reference' => (string) Str::uuid(),
                    'reporter_id' => $candidate->id,
                    'target_type' => 'job',
                    'target_id' => $savedDemoJob->id,
                    'category' => 'other',
                    'details' => 'Predstavitvena prijava za prikaz administrativnega postopka pregleda.',
                    'status' => 'open',
                ],
            );
        });
    }

    private function demoUser(string $email, string $name, int $roleId): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => $name,
            'role_id' => $roleId,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ]);

        if (! is_string($user->password) || ! Hash::check(self::DEMO_PASSWORD, $user->password)) {
            $user->password = self::DEMO_PASSWORD;
        }

        $user->save();

        return $user;
    }

    /** @return list<array<string, mixed>> */
    private function jobs(): array
    {
        $description = 'Pridruži se prijazni ekipi v fiktivnem podjetju. Delo vključuje jasno mentorstvo, urejeno uvajanje in možnost razvoja novih znanj.';

        return [
            [
                'slug' => 'student-php-pomocnik', 'company' => 'alpska-koda', 'category' => 'informacijska-tehnologija',
                'location' => 'ljubljana', 'skills' => ['php', 'laravel', 'git'], 'type' => JobType::Student,
                'workplace' => Workplace::Hybrid, 'title' => 'Študentski PHP pomočnik', 'description' => $description,
                'featured' => true, 'published_days_ago' => 1,
                'details' => ['gross_hourly_rate' => 12.50, 'estimated_net_hourly_rate' => 10.58, 'weekly_hours' => 20, 'schedule' => 'Po dogovoru med tednom', 'student_status_required' => true, 'minimum_age' => 18, 'work_type' => 'recurring', 'referral_required' => true, 'paid_training' => true],
            ],
            [
                'slug' => 'student-podpora-strankam', 'company' => 'zelena-pot-labs', 'category' => 'prodaja-in-trzenje',
                'location' => 'maribor', 'skills' => ['storitev-za-stranke', 'slovenscina', 'anglescina'], 'type' => JobType::Student,
                'workplace' => Workplace::OnSite, 'title' => 'Študentska podpora strankam', 'description' => $description,
                'featured' => false, 'published_days_ago' => 2,
                'details' => ['gross_hourly_rate' => 9.80, 'weekly_hours' => 24, 'schedule' => 'Izmensko delo', 'student_status_required' => true, 'minimum_age' => 18, 'work_type' => 'temporary', 'referral_required' => true, 'paid_training' => true],
            ],
            [
                'slug' => 'student-vnos-podatkov', 'company' => 'alpska-koda', 'category' => 'administracija',
                'location' => 'koper', 'skills' => ['excel', 'slovenscina'], 'type' => JobType::Student,
                'workplace' => Workplace::Remote, 'title' => 'Študentski vnos podatkov', 'description' => $description,
                'featured' => false, 'published_days_ago' => 3,
                'details' => ['gross_hourly_rate' => 10.20, 'weekly_hours' => 16, 'schedule' => 'Dopoldne ali popoldne', 'student_status_required' => true, 'minimum_age' => 16, 'work_type' => 'temporary', 'referral_required' => true, 'paid_training' => false],
            ],
            [
                'slug' => 'backend-php-razvijalec', 'company' => 'alpska-koda', 'category' => 'informacijska-tehnologija',
                'location' => 'ljubljana', 'skills' => ['php', 'laravel', 'postgresql', 'docker'], 'type' => JobType::Career,
                'workplace' => Workplace::Hybrid, 'title' => 'Backend PHP razvijalec', 'description' => $description,
                'featured' => true, 'published_days_ago' => 1,
                'details' => ['salary_min' => 2500, 'salary_max' => 3500, 'salary_basis' => 'monthly', 'salary_type' => 'gross', 'employment_type' => 'full_time', 'contract_type' => 'permanent', 'seniority_level' => 'mid', 'experience_years' => 3, 'visa_support' => false, 'benefits' => ['Hibridno delo', 'Izobraževalni proračun'], 'probation_months' => 3],
            ],
            [
                'slug' => 'vue-typescript-razvijalec', 'company' => 'zelena-pot-labs', 'category' => 'informacijska-tehnologija',
                'location' => 'kranj', 'skills' => ['vue-js', 'typescript', 'rest-api'], 'type' => JobType::Career,
                'workplace' => Workplace::Remote, 'title' => 'Vue in TypeScript razvijalec', 'description' => $description,
                'featured' => false, 'published_days_ago' => 4,
                'details' => ['salary_min' => 2400, 'salary_max' => 3200, 'salary_basis' => 'monthly', 'salary_type' => 'gross', 'employment_type' => 'full_time', 'contract_type' => 'permanent', 'seniority_level' => 'mid', 'experience_years' => 2, 'visa_support' => true, 'benefits' => ['Delo na daljavo', 'Prilagodljiv urnik'], 'probation_months' => 3],
            ],
            [
                'slug' => 'devops-inzenir', 'company' => 'alpska-koda', 'category' => 'informacijska-tehnologija',
                'location' => 'novo-mesto', 'skills' => ['docker', 'redis', 'rabbitmq', 'elasticsearch'], 'type' => JobType::Career,
                'workplace' => Workplace::Hybrid, 'title' => 'DevOps inženir', 'description' => $description,
                'featured' => false, 'published_days_ago' => 5,
                'details' => ['salary_min' => 3000, 'salary_max' => 4200, 'salary_basis' => 'monthly', 'salary_type' => 'gross', 'employment_type' => 'full_time', 'contract_type' => 'permanent', 'seniority_level' => 'senior', 'experience_years' => 5, 'visa_support' => false, 'benefits' => ['Dodatno zdravstveno zavarovanje', 'Certifikati'], 'probation_months' => 6],
            ],
        ];
    }
}
