<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $table): void {
            $table->timestamp('publicly_available_at')->nullable();
            $table->index('publicly_available_at', 'jobs_publicly_available_at_idx');
        });

        DB::table('jobs')
            ->select(['id', 'moderated_at', 'published_at'])
            ->where('status', 'published')
            ->where('moderation_status', 'approved')
            ->orderBy('id')
            ->eachById(function (object $job): void {
                $moderatedAt = $job->moderated_at === null
                    ? null
                    : Carbon::parse($job->moderated_at);
                $publishedAt = $job->published_at === null
                    ? null
                    : Carbon::parse($job->published_at);

                $publiclyAvailableAt = match (true) {
                    $moderatedAt === null => $publishedAt,
                    $publishedAt === null => $moderatedAt,
                    $moderatedAt->greaterThan($publishedAt) => $moderatedAt,
                    default => $publishedAt,
                };

                if ($publiclyAvailableAt === null) {
                    return;
                }

                DB::table('jobs')
                    ->where('id', $job->id)
                    ->update(['publicly_available_at' => $publiclyAvailableAt]);
            });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table): void {
            $table->dropIndex('jobs_publicly_available_at_idx');
            $table->dropColumn('publicly_available_at');
        });
    }
};
