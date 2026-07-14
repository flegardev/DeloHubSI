<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const INDEX = 'resumes_one_active_default_per_candidate_idx';

    public function up(): void
    {
        $duplicateCandidateIds = DB::table('resumes')
            ->select('candidate_profile_id')
            ->where('is_default', true)
            ->whereNull('deleted_at')
            ->groupBy('candidate_profile_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('candidate_profile_id');

        foreach ($duplicateCandidateIds as $candidateProfileId) {
            $keptId = DB::table('resumes')
                ->where('candidate_profile_id', $candidateProfileId)
                ->where('is_default', true)
                ->whereNull('deleted_at')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->value('id');

            DB::table('resumes')
                ->where('candidate_profile_id', $candidateProfileId)
                ->where('is_default', true)
                ->whereNull('deleted_at')
                ->where('id', '!=', $keptId)
                ->update(['is_default' => false]);
        }

        $trueLiteral = DB::connection()->getDriverName() === 'pgsql' ? 'TRUE' : '1';

        DB::statement(sprintf(
            'CREATE UNIQUE INDEX %s ON resumes (candidate_profile_id) WHERE is_default = %s AND deleted_at IS NULL',
            self::INDEX,
            $trueLiteral,
        ));
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS '.self::INDEX);
    }
};
