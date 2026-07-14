<?php

namespace Tests\Feature\Api\V1;

use App\Enums\CompanyVerificationStatus;
use App\Enums\JobModerationStatus;
use App\Enums\JobStatus;
use App\Enums\JobType;
use App\Enums\RoleName;
use App\Enums\Workplace;
use App\Models\Category;
use App\Models\Company;
use App\Models\Job;
use App\Models\Location;
use App\Models\Role;
use App\Models\Skill;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class JobBoardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleAndPermissionSeeder::class, ReferenceDataSeeder::class]);
    }

    public function test_public_jobs_are_filtered_and_return_the_frontend_summary_contract(): void
    {
        $employer = $this->user(RoleName::Employer);
        $company = $this->company($employer, verified: true);
        $studentJob = $this->job($company, $employer, JobType::Student, JobStatus::Published, [
            'title' => 'Mladi razvijalec',
            'slug' => 'mladi-razvijalec',
        ]);
        $this->job($company, $employer, JobType::Career, JobStatus::Published, [
            'title' => 'Vue strokovnjak',
            'slug' => 'vue-strokovnjak',
            'location_id' => Location::query()->where('slug', 'maribor')->value('id'),
            'workplace' => Workplace::Remote,
        ]);
        $this->job($company, $employer, JobType::Student, JobStatus::Draft, [
            'title' => 'Skriti osnutek',
            'slug' => 'skriti-osnutek',
        ]);

        $response = $this->getJson('/api/v1/jobs?type=student&search=Laravel&location=Ljubljana&workplace=hybrid&category=informacijska-tehnologija');

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $studentJob->id)
            ->assertJsonPath('data.0.location', 'Ljubljana')
            ->assertJsonPath('data.0.compensation', '12,50 € / h')
            ->assertJsonPath('data.0.company.verified', true)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonStructure([
                'data' => [[
                    'id', 'slug', 'title', 'type', 'location', 'workplace', 'compensation',
                    'published_at', 'featured', 'company' => ['id', 'name', 'logo_url', 'verified'], 'skills',
                ]],
                'links',
                'meta',
            ]);

        $this->getJson('/api/v1/jobs?search=Vue')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.slug', 'vue-strokovnjak');
    }

    public function test_public_detail_only_exposes_active_published_jobs(): void
    {
        $employer = $this->user(RoleName::Employer);
        $company = $this->company($employer, verified: true);
        $published = $this->job($company, $employer, JobType::Career, JobStatus::Published, [
            'slug' => 'php-arhitekt',
            'title' => 'PHP arhitekt',
        ]);
        $draft = $this->job($company, $employer, JobType::Career, JobStatus::Draft, [
            'slug' => 'zasebni-osnutek',
        ]);

        $this->getJson('/api/v1/jobs/'.$published->slug)
            ->assertOk()
            ->assertJsonPath('data.slug', 'php-arhitekt')
            ->assertJsonPath('data.category.slug', 'informacijska-tehnologija')
            ->assertJsonPath('data.details.salary_basis', 'monthly')
            ->assertJsonPath('data.details.benefits.0', 'Mentorstvo')
            ->assertJsonPath('data.expires_at', today()->addMonth()->toDateString())
            ->assertJsonStructure(['data' => ['description', 'category', 'details']]);

        $this->getJson('/api/v1/jobs/'.$draft->slug)->assertNotFound();
    }

    public function test_reference_endpoints_return_seeded_slovenian_taxonomies(): void
    {
        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Informacijska tehnologija', 'slug' => 'informacijska-tehnologija']);

        $this->getJson('/api/v1/locations')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Ljubljana', 'slug' => 'ljubljana', 'region' => 'Osrednjeslovenska']);

        $this->getJson('/api/v1/skills')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Laravel', 'slug' => 'laravel']);
    }

    public function test_candidate_cannot_access_employer_endpoints(): void
    {
        Sanctum::actingAs($this->user(RoleName::Candidate));

        $this->getJson('/api/v1/employer/companies')->assertForbidden();
        $this->postJson('/api/v1/employer/companies', ['name' => 'Ni dovoljeno'])->assertForbidden();
        $this->getJson('/api/v1/employer/jobs')->assertForbidden();
    }

    public function test_company_creation_is_pending_and_makes_the_caller_owner(): void
    {
        $employer = $this->user(RoleName::Employer);
        Sanctum::actingAs($employer);

        $response = $this->postJson('/api/v1/employer/companies', [
            'name' => 'Nova Demo Družba',
            'registration_number' => 'DEMO-REG-42',
            'description' => 'Fiktivna družba za preverjanje delovanja.',
            'website' => 'https://example.com/nova-druzba',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.verification_status', CompanyVerificationStatus::Pending->value)
            ->assertJsonPath('data.verified', false)
            ->assertJsonPath('data.website', 'https://example.com/nova-druzba')
            ->assertJsonPath('data.registration_number', 'DEMO-REG-42');

        $companyId = $response->json('data.id');
        $this->assertDatabaseHas('company_members', [
            'company_id' => $companyId,
            'user_id' => $employer->id,
            'role' => 'owner',
        ]);
    }

    public function test_employer_cannot_read_or_mutate_another_company_job(): void
    {
        $owner = $this->user(RoleName::Employer);
        $intruder = $this->user(RoleName::Employer);
        $company = $this->company($owner, verified: true);
        $job = $this->job($company, $owner, JobType::Student, JobStatus::Draft);
        Sanctum::actingAs($intruder);

        $this->getJson('/api/v1/employer/jobs')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/employer/jobs/'.$job->id)->assertForbidden();
        $this->patchJson('/api/v1/employer/jobs/'.$job->id, ['type' => JobType::Career->value])->assertForbidden();
        $this->postJson('/api/v1/employer/jobs/'.$job->id.'/publish')->assertForbidden();
        $this->deleteJson('/api/v1/employer/jobs/'.$job->id)->assertForbidden();
    }

    public function test_employer_job_list_is_paginated_and_tenant_scoped(): void
    {
        $employer = $this->user(RoleName::Employer);
        $company = $this->company($employer, verified: true);
        foreach (range(1, 21) as $index) {
            $this->job($company, $employer, JobType::Career, JobStatus::Draft, [
                'title' => 'Oglas '.$index,
            ]);
        }

        $otherEmployer = $this->user(RoleName::Employer);
        $otherCompany = $this->company($otherEmployer, verified: true, name: 'Drugo podjetje');
        $this->job($otherCompany, $otherEmployer, JobType::Career, JobStatus::Draft);

        Sanctum::actingAs($employer);

        $this->getJson('/api/v1/employer/jobs')
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('data.0.company_id', $company->id)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 21);

        $this->getJson('/api/v1/employer/jobs?page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.company_id', $company->id)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.total', 21);
    }

    public function test_typed_payloads_reject_mixed_or_invalid_details(): void
    {
        $employer = $this->user(RoleName::Employer);
        $company = $this->company($employer);
        Sanctum::actingAs($employer);

        $invalidStudent = $this->studentPayload($company);
        unset($invalidStudent['student_details']);
        $invalidStudent['career_details'] = [
            'salary_basis' => 'monthly',
            'employment_type' => 'full_time',
            'contract_type' => 'permanent',
            'seniority_level' => 'entry',
        ];

        $this->postJson('/api/v1/employer/jobs', $invalidStudent)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['student_details', 'career_details']);

        $invalidCareer = $this->careerPayload($company);
        $invalidCareer['career_details']['salary_min'] = 3000;
        $invalidCareer['career_details']['salary_max'] = 2000;
        $invalidCareer['career_details']['benefits'] = 'Delo od doma';

        $this->postJson('/api/v1/employer/jobs', $invalidCareer)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['career_details.salary_max', 'career_details.benefits']);

        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_employer_can_create_update_publish_pause_close_and_soft_delete_a_job(): void
    {
        $employer = $this->user(RoleName::Employer);
        $company = $this->company($employer, verified: true);
        Sanctum::actingAs($employer);

        $create = $this->postJson('/api/v1/employer/jobs', $this->studentPayload($company))
            ->assertCreated()
            ->assertJsonPath('data.status', JobStatus::Draft->value)
            ->assertJsonPath('data.details.gross_hourly_rate', '12.50');

        $jobId = $create->json('data.id');
        $slug = $create->json('data.slug');

        $this->patchJson('/api/v1/employer/jobs/'.$jobId, [
            'title' => 'Posodobljeno študentsko delo',
            'student_details' => [
                'weekly_hours' => 25,
                'schedule' => 'Tri dni na teden',
            ],
        ])->assertOk()
            ->assertJsonPath('data.title', 'Posodobljeno študentsko delo')
            ->assertJsonPath('data.details.weekly_hours', 25);

        $this->postJson('/api/v1/employer/jobs/'.$jobId.'/publish')
            ->assertOk()
            ->assertJsonPath('data.status', JobStatus::Published->value)
            ->assertJsonPath('data.moderation_status', JobModerationStatus::Pending->value);
        $this->getJson('/api/v1/jobs/'.$slug)->assertNotFound();

        Job::query()->whereKey($jobId)->update([
            'moderation_status' => JobModerationStatus::Approved->value,
            'moderated_at' => now(),
            'publicly_available_at' => now(),
        ]);
        $this->getJson('/api/v1/jobs/'.$slug)->assertOk();

        $this->postJson('/api/v1/employer/jobs/'.$jobId.'/pause')
            ->assertOk()
            ->assertJsonPath('data.status', JobStatus::Paused->value);
        $this->getJson('/api/v1/jobs/'.$slug)->assertNotFound();

        $this->postJson('/api/v1/employer/jobs/'.$jobId.'/publish')
            ->assertOk()
            ->assertJsonPath('data.status', JobStatus::Published->value);
        $this->postJson('/api/v1/employer/jobs/'.$jobId.'/close')
            ->assertOk()
            ->assertJsonPath('data.status', JobStatus::Closed->value);
        $this->deleteJson('/api/v1/employer/jobs/'.$jobId)->assertNoContent();

        $this->assertSoftDeleted('jobs', ['id' => $jobId]);
    }

    public function test_publish_requires_a_verified_company_and_complete_details(): void
    {
        $employer = $this->user(RoleName::Employer);
        $pendingCompany = $this->company($employer);
        Sanctum::actingAs($employer);

        $pendingJobId = $this->postJson('/api/v1/employer/jobs', $this->studentPayload($pendingCompany))
            ->assertCreated()
            ->json('data.id');
        $this->postJson('/api/v1/employer/jobs/'.$pendingJobId.'/publish')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('company_id');

        $verifiedCompany = $this->company($employer, verified: true, name: 'Druga družba');
        $payload = $this->careerPayload($verifiedCompany);
        unset($payload['career_details']['salary_min'], $payload['career_details']['salary_max']);
        $incompleteJobId = $this->postJson('/api/v1/employer/jobs', $payload)
            ->assertCreated()
            ->json('data.id');

        $this->postJson('/api/v1/employer/jobs/'.$incompleteJobId.'/publish')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('career_details.salary_min');
    }

    public function test_published_pending_jobs_cannot_be_updated_into_an_unpublishable_state(): void
    {
        $employer = $this->user(RoleName::Employer);
        $company = $this->company($employer, verified: true);
        Sanctum::actingAs($employer);

        $careerId = $this->postJson('/api/v1/employer/jobs', $this->careerPayload($company))
            ->assertCreated()
            ->json('data.id');
        $this->postJson('/api/v1/employer/jobs/'.$careerId.'/publish')->assertOk();

        $this->patchJson('/api/v1/employer/jobs/'.$careerId, ['expires_at' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('expires_at');
        $this->patchJson('/api/v1/employer/jobs/'.$careerId, [
            'career_details' => ['salary_min' => null],
        ])->assertUnprocessable()->assertJsonValidationErrors('career_details.salary_min');

        $career = Job::query()->findOrFail($careerId);
        $this->assertNotNull($career->expires_at);
        $this->assertSame('2500.00', $career->careerDetails?->salary_min);

        $studentId = $this->postJson('/api/v1/employer/jobs', $this->studentPayload($company))
            ->assertCreated()
            ->json('data.id');
        $this->postJson('/api/v1/employer/jobs/'.$studentId.'/publish')->assertOk();
        $this->patchJson('/api/v1/employer/jobs/'.$studentId, [
            'student_details' => [
                'weekly_hours' => null,
                'schedule' => null,
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors('student_details');

        $student = Job::query()->findOrFail($studentId);
        $this->assertSame(20, $student->studentDetails?->weekly_hours);
        $this->assertSame('Dva do tri dni tedensko', $student->studentDetails?->schedule);
    }

    private function user(RoleName $roleName): User
    {
        $role = Role::query()->where('name', $roleName->value)->firstOrFail();

        return User::factory()->create(['role_id' => $role->id]);
    }

    private function company(User $owner, bool $verified = false, string $name = 'Testno podjetje'): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'verification_status' => $verified
                ? CompanyVerificationStatus::Verified
                : CompanyVerificationStatus::Pending,
            'verified_at' => $verified ? now() : null,
        ]);
        $company->members()->attach($owner->id, ['role' => 'owner']);

        return $company;
    }

    /** @param array<string, mixed> $overrides */
    private function job(
        Company $company,
        User $creator,
        JobType $type,
        JobStatus $status,
        array $overrides = [],
    ): Job {
        $category = Category::query()->where('slug', 'informacijska-tehnologija')->firstOrFail();
        $location = Location::query()->where('slug', 'ljubljana')->firstOrFail();
        $job = Job::query()->create([
            'company_id' => $company->id,
            'category_id' => $category->id,
            'location_id' => $location->id,
            'created_by' => $creator->id,
            'type' => $type,
            'status' => $status,
            'moderation_status' => $status === JobStatus::Published
                ? JobModerationStatus::Approved
                : JobModerationStatus::Pending,
            'workplace' => Workplace::Hybrid,
            'slug' => 'job-'.Str::lower(Str::random(10)),
            'title' => 'Testno delovno mesto',
            'description' => 'Dovolj dolg in jasen opis testnega delovnega mesta za vse zainteresirane kandidate.',
            'featured' => false,
            'published_at' => $status === JobStatus::Published ? now()->subHour() : null,
            'publicly_available_at' => $status === JobStatus::Published ? now()->subHour() : null,
            'expires_at' => today()->addMonth(),
            ...$overrides,
        ]);

        if ($type === JobType::Student) {
            $job->studentDetails()->create([
                'gross_hourly_rate' => 12.50,
                'estimated_net_hourly_rate' => 10.50,
                'weekly_hours' => 20,
                'schedule' => 'Po dogovoru',
                'referral_required' => true,
                'paid_training' => true,
            ]);
        } else {
            $job->careerDetails()->create([
                'salary_min' => 2500,
                'salary_max' => 3500,
                'salary_basis' => 'monthly',
                'employment_type' => 'full_time',
                'contract_type' => 'permanent',
                'seniority_level' => 'mid',
                'experience_years' => 3,
                'benefits' => ['Mentorstvo'],
            ]);
        }

        $job->skills()->attach(Skill::query()->where('slug', $type === JobType::Student ? 'laravel' : 'vue-js')->value('id'));

        return $job;
    }

    /** @return array<string, mixed> */
    private function studentPayload(Company $company): array
    {
        return [
            'company_id' => $company->id,
            'type' => JobType::Student->value,
            'title' => 'Študentski Laravel razvijalec',
            'description' => 'Priložnost za študenta, ki želi pridobiti praktične izkušnje v razvojni ekipi.',
            'category_id' => Category::query()->where('slug', 'informacijska-tehnologija')->value('id'),
            'location_id' => Location::query()->where('slug', 'ljubljana')->value('id'),
            'workplace' => Workplace::Hybrid->value,
            'expires_at' => today()->addMonth()->toDateString(),
            'skill_ids' => [Skill::query()->where('slug', 'laravel')->value('id')],
            'student_details' => [
                'gross_hourly_rate' => 12.50,
                'estimated_net_hourly_rate' => 10.50,
                'weekly_hours' => 20,
                'schedule' => 'Dva do tri dni tedensko',
                'referral_required' => true,
                'paid_training' => true,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function careerPayload(Company $company): array
    {
        return [
            'company_id' => $company->id,
            'type' => JobType::Career->value,
            'title' => 'Backend Laravel razvijalec',
            'description' => 'Iščemo izkušenega razvijalca za dolgoročno delo na sodobnih spletnih produktih.',
            'category_id' => Category::query()->where('slug', 'informacijska-tehnologija')->value('id'),
            'location_id' => Location::query()->where('slug', 'ljubljana')->value('id'),
            'workplace' => Workplace::Hybrid->value,
            'expires_at' => today()->addMonth()->toDateString(),
            'skill_ids' => [Skill::query()->where('slug', 'laravel')->value('id')],
            'career_details' => [
                'salary_min' => 2500,
                'salary_max' => 3500,
                'salary_basis' => 'monthly',
                'employment_type' => 'full_time',
                'contract_type' => 'permanent',
                'seniority_level' => 'mid',
                'experience_years' => 3,
                'benefits' => ['Mentorstvo', 'Hibridno delo'],
                'probation_months' => 3,
            ],
        ];
    }
}
