<?php

namespace App\Enums;

enum ApplicationStatus: string
{
    case Submitted = 'submitted';
    case Reviewing = 'reviewing';
    case Shortlisted = 'shortlisted';
    case Interview = 'interview';
    case Offer = 'offer';
    case Hired = 'hired';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    /** @return list<self> */
    public function employerTransitions(): array
    {
        return match ($this) {
            self::Submitted => [self::Reviewing, self::Rejected],
            self::Reviewing => [self::Shortlisted, self::Rejected],
            self::Shortlisted => [self::Interview, self::Rejected],
            self::Interview => [self::Offer, self::Rejected],
            self::Offer => [self::Hired, self::Rejected],
            self::Hired, self::Rejected, self::Withdrawn => [],
        };
    }

    public function canBeWithdrawn(): bool
    {
        return in_array($this, [
            self::Submitted,
            self::Reviewing,
            self::Shortlisted,
            self::Interview,
            self::Offer,
        ], true);
    }
}
