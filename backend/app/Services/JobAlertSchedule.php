<?php

namespace App\Services;

use App\Enums\AlertFrequency;
use Illuminate\Support\Carbon;

final class JobAlertSchedule
{
    public function nextRun(AlertFrequency $frequency, Carbon $from): Carbon
    {
        return match ($frequency) {
            AlertFrequency::Daily => $from->copy()->addDay(),
            AlertFrequency::Weekly => $from->copy()->addWeek(),
        };
    }
}
