<?php

namespace App\Enums;

enum CandidateProfileType: string
{
    case Student = 'student';
    case Career = 'career';
    case Both = 'both';
}
