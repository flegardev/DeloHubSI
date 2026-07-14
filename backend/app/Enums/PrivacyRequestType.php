<?php

namespace App\Enums;

enum PrivacyRequestType: string
{
    case Export = 'export';
    case Restriction = 'restriction';
    case Erasure = 'erasure';
}
