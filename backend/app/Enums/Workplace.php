<?php

namespace App\Enums;

enum Workplace: string
{
    case OnSite = 'on_site';
    case Hybrid = 'hybrid';
    case Remote = 'remote';
}
