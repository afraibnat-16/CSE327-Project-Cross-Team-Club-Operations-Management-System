<?php

namespace App\Services;

use App\Enums\Office;
use App\Enums\Stage;
use App\Patterns\Adapter\SponsorData;

/**
 * Turns a sponsor into the short words the Coordinator's table shows for each
 * team and for the booth overall. It only reads through SponsorData, so it
 * works the same for a database sponsor and for a test array.
 */
final class BoothSummary
{
    // What Corporate has done.
    public static function corporate(SponsorData $sponsor): string
    {
        if ($sponsor->stage() === Stage::Cancelled) {
            return 'Cancelled';
        }

        return $sponsor->dealFinalized() ? 'Done' : 'Negotiating';
    }

    // Where Admin is: unclaimed, or the first approval that is still open.
    public static function admin(SponsorData $sponsor, bool $claimed): string
    {
        if (! $sponsor->dealFinalized() || $sponsor->stage() === Stage::Cancelled) {
            return '–';
        }
        if (! $claimed) {
            return 'Unclaimed';
        }
        if ($sponsor->approvalStatus(Office::StudentAffairs) !== 'approved') {
            return 'Student Affairs';
        }
        if ($sponsor->approvalStatus(Office::OpsManagement) !== 'approved') {
            return 'O&M';
        }
        if ($sponsor->approvalStatus(Office::GatePass) !== 'approved') {
            return 'Gate pass';
        }

        return 'Done';
    }

    // Where Provision is: nothing to do yet, no crew, planning, or set up.
    public static function provision(SponsorData $sponsor, bool $hasCrew): string
    {
        return match ($sponsor->stage()) {
            Stage::Negotiation, Stage::Approval, Stage::Cancelled => '–',
            default => $sponsor->setupArranged() ? 'Set up' : ($hasCrew ? 'Planning' : 'No crew'),
        };
    }

    // The booth overall, in one phrase.
    public static function overall(SponsorData $sponsor, bool $claimed): string
    {
        return match ($sponsor->stage()) {
            Stage::Negotiation => 'In negotiation',
            Stage::Approval => $claimed ? 'Approvals' : 'Waiting for Admin',
            default => $sponsor->stage()->label(),
        };
    }
}
