<?php

namespace App\Observers;

use App\Models\CompanyInvitation;
use App\Services\DomainEvents\DomainEventRecorder;

final class CompanyInvitationObserver
{
    public function __construct(private readonly DomainEventRecorder $events) {}

    public function updated(CompanyInvitation $invitation): void
    {
        if (! $invitation->wasChanged('accepted_at') || $invitation->accepted_at === null) {
            return;
        }

        $this->events->record('company.invitation.accepted', 'company_invitation', $invitation->id, [
            'invitation_id' => $invitation->id,
            'company_id' => $invitation->company_id,
            'member_id' => $invitation->accepted_by,
            'member_role' => $invitation->role,
        ]);
    }
}
