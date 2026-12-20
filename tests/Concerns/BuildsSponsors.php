<?php

namespace Tests\Concerns;

use App\Enums\BoothLocation;
use App\Enums\Office;
use App\Enums\Team;
use App\Models\Sponsor;
use App\Models\User;
use App\Patterns\Builder\SponsorBuilder;
use App\Patterns\Support\Actor;
use App\Services\Services;

/**
 * Test helpers that walk a sponsor through the workflow using the real
 * services, so each test can start from the point it cares about.
 * Use this in a test class that has RefreshDatabase and calls $this->seed().
 */
trait BuildsSponsors
{
    // The Actor for the seeded member of one team (e.g. 'admin').
    protected function actorFor(string $team): Actor
    {
        $user = User::where('team', $team)->firstOrFail();

        return new Actor($user->id, $user->name, Team::from($team));
    }

    // A finalized sponsor with two event days, waiting in the Approval stage.
    protected function sponsorAtApproval(): int
    {
        $corporate = $this->actorFor('corporate');

        // items and setup_needs are required fields, so give them a value.
        $data = (new SponsorBuilder)
            ->name('Test Co')
            ->contact('Rafi', '01700000000', 'rafi@example.com')
            ->amount(50000)
            ->items('Test materials')
            ->build();
        $data['setup_needs'] = 'One table';
        $data['representative'] = ['name' => 'Rafi', 'phone' => '01700000000'];
        // One event_days row per day, the same way the Corporate form saves a date range.
        $data['event_dates'] = ['2026-12-08', '2026-12-09'];

        $id = Services::sponsors()->createSponsor($data, $corporate);
        Services::sponsors()->finalizeDeal($id, $corporate);

        return $id;
    }

    // Claimed by the Admin member, with Student Affairs approved: now in Logistics.
    protected function sponsorInLogistics(): int
    {
        $id = $this->sponsorAtApproval();
        $admin = $this->actorFor('admin');

        Services::approvals()->claimSponsor($id, $admin);
        Services::approvals()->submitApproval($id, Office::StudentAffairs, null, $admin);
        Services::approvals()->decideApproval($id, Office::StudentAffairs, true, null, $admin);

        return $id;
    }

    // Everything the Admin team does: O&M approved and every gate pass issued.
    protected function approveEverything(int $id): void
    {
        $admin = $this->actorFor('admin');
        $approvals = Services::approvals();

        $approvals->submitApproval($id, Office::OpsManagement, null, $admin);
        $approvals->decideApproval($id, Office::OpsManagement, true, null, $admin);

        foreach (Sponsor::findOrFail($id)->eventDays as $day) {
            $approvals->markGatePass($id, $day->id, 'entry', $admin);
            $approvals->markGatePass($id, $day->id, 'exit', $admin);
        }
    }

    // Everything the Provision team does: a crew member, a spot and "set up" for every day.
    protected function setUpEverything(int $id): void
    {
        $provision = $this->actorFor('provision');
        $logistics = Services::logistics();

        $logistics->addCrewMember($id, $provision->id, $provision);

        foreach (Sponsor::findOrFail($id)->eventDays as $day) {
            $logistics->setLocation($day->id, BoothLocation::NacMiddle, $provision);
            $logistics->setSetupDone($day->id, true, $provision);
        }
    }

    // A sponsor that is fully Ready to arrive.
    protected function sponsorReady(): int
    {
        $id = $this->sponsorInLogistics();
        $this->approveEverything($id);
        $this->setUpEverything($id);

        return $id;
    }
}
