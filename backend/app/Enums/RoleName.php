<?php

namespace App\Enums;

enum RoleName: string
{
    case Candidate = 'candidate';
    case Employer = 'employer';
    case Admin = 'admin';
}
