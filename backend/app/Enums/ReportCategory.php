<?php

namespace App\Enums;

enum ReportCategory: string
{
    case Spam = 'spam';
    case Fraud = 'fraud';
    case Discrimination = 'discrimination';
    case Privacy = 'privacy';
    case Other = 'other';
}
