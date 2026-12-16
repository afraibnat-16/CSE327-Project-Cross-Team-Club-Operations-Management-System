<?php

namespace Database\Seeders;

use App\Enums\BoothLocation;
use App\Enums\Office;
use App\Enums\Team;
use App\Models\Approval;
use App\Models\Sponsor;
use App\Models\User;
use App\Patterns\Builder\SponsorBuilder;
use App\Patterns\Support\Actor;
use App\Services\Services;
use Illuminate\Database\Seeder;

/**
 * Demo data for the presentation.
 * Run: php artisan migrate:fresh  then  php artisan db:seed --class=DemoSeeder
 *
 * Every state change goes through the real services (Proxy, rules, logging,
 * notices), so the demo data obeys the same rules as the app. The only direct
 * writes are for backdating dates ("unclaimed for 3 days", "waiting 3 days").
 * All passwords are "password".
 */
class DemoSeeder extends Seeder
{
    // The members of each team, keyed by first name.
    private array $users = [];

    public function run(): void
    {
        $this->makeMembers();

        $sponsors = Services::sponsors();
        $approvals = Services::approvals();
        $logistics = Services::logistics();

        $rafi = $this->actor('rafi');
        $mehjabin = $this->actor('mehjabin');
        $farhan = $this->actor('farhan');
        $tasnim = $this->actor('tasnim');
        $ayon = $this->actor('ayon');
        $imran = $this->actor('imran');
        $nusrat = $this->actor('nusrat');
        $sabbir = $this->actor('sabbir');

        // 1. Kite Coffee: still negotiating, two notes.
        $kite = $this->create($rafi, 'Kite Coffee', 'Booth', 'Nabila Rahman', '01911100001', null, 'Free coffee samples', null, false, ['2026-12-10', '2026-12-11']);
        $sponsors->addNote($kite, 'They want a spot near the main gate.', null, $rafi);
        $sponsors->addNote($kite, 'Expected to sign the MoU by 28 November.', now()->addDays(4)->toDateString(), $rafi);

        // 2. Pixel Forge Studio: negotiating, one note due in 2 days.
        $pixel = $this->create($mehjabin, 'Pixel Forge Studio', 'Booth', 'Shafin Alam', '01911100002', null, 'Game demo stand', null, false, ['2026-12-12']);
        $sponsors->addNote($pixel, 'Waiting for their manager to confirm the budget.', now()->addDays(2)->toDateString(), $mehjabin);

        // 3. Spark Robotics: finalized, nobody has claimed it yet (1 day).
        $spark = $this->create($farhan, 'Spark Robotics', 'Sponsor', 'Dr. Kamal Hossain', '01911100003', 35000, 'Robot demo and banners', 'A robot demo area and two tables', true, ['2026-12-11', '2026-12-12']);
        $sponsors->finalizeDeal($spark, $farhan);
        $this->backdateDeal($spark, 1);

        // 4. Lumen Print House: finalized, unclaimed for 3 days.
        $lumen = $this->create($rafi, 'Lumen Print House', 'Booth', 'Tahmina Akter', '01911100004', 15000, 'Printed posters', 'One table', false, ['2026-12-10']);
        $sponsors->finalizeDeal($lumen, $rafi);
        $this->backdateDeal($lumen, 3);

        // 5. Orbit Telecom: Tasnim claimed it and submitted Student Affairs.
        $orbit = $this->create($mehjabin, 'Orbit Telecom', 'Sponsor', 'Arman Chowdhury', '01911100005', 50000, 'SIM booth and goodies', 'Two tables and banners', false, ['2026-12-09']);
        $sponsors->finalizeDeal($orbit, $mehjabin);
        $approvals->claimSponsor($orbit, $tasnim);
        $approvals->submitApproval($orbit, Office::StudentAffairs, 'SA-2026-014', $tasnim);

        // 6. Nimbus Cloud: assigned by Sabbir, in Logistics, O&M submitted 3 days ago.
        $nimbus = $this->create($farhan, 'Nimbus Cloud Ltd', 'Booth', 'Sadia Parveen', '01911100006', 30000, 'Cloud credits for students', 'One table, a big screen', true, ['2026-12-08', '2026-12-09']);
        $sponsors->finalizeDeal($nimbus, $farhan);
        $approvals->assignSponsor($nimbus, $this->users['tasnim']->id, $sabbir);
        $approvals->submitApproval($nimbus, Office::StudentAffairs, null, $tasnim);
        $approvals->decideApproval($nimbus, Office::StudentAffairs, true, null, $tasnim);
        $approvals->submitApproval($nimbus, Office::OpsManagement, null, $tasnim);
        $this->backdateApproval($nimbus, Office::OpsManagement, 3);
        $logistics->addCrewMember($nimbus, $this->users['imran']->id, $imran);
        $this->setSpots($nimbus, BoothLocation::NacMiddle, $imran);

        // 7. Brightpath Academy: everything done, Ready.
        $bright = $this->create($rafi, 'Brightpath Academy', 'Booth', 'Farida Yasmin', '01911100007', 40000, 'Course brochures', 'Two tables', false, ['2026-12-08', '2026-12-09', '2026-12-10']);
        $sponsors->finalizeDeal($bright, $rafi);
        $approvals->claimSponsor($bright, $ayon);
        $this->approveOffice($bright, Office::StudentAffairs, $ayon);
        $this->approveOffice($bright, Office::OpsManagement, $ayon);
        $this->issueAllPasses($bright, $ayon);
        $logistics->addCrewMember($bright, $this->users['nusrat']->id, $nusrat);
        $this->setSpots($bright, BoothLocation::SacMiddle, $nusrat);
        foreach (Sponsor::findOrFail($bright)->eventDays as $day) {
            $logistics->setSetupDone($day->id, true, $nusrat);
        }

        // 8. DataLeaf Analytics: approvals done, gate passes missing.
        $data = $this->create($mehjabin, 'DataLeaf Analytics', 'Booth', 'Rubel Hasan', '01911100008', 25000, 'Free data workshop', 'One table', false, ['2026-12-08']);
        $sponsors->finalizeDeal($data, $mehjabin);
        $approvals->claimSponsor($data, $tasnim);
        $this->approveOffice($data, Office::StudentAffairs, $tasnim);
        $this->approveOffice($data, Office::OpsManagement, $tasnim);
        $logistics->addCrewMember($data, $this->users['imran']->id, $imran);
        $this->setSpots($data, BoothLocation::NacFront, $imran);

        // 9. Greenline Bikes: approvals done, no gate pass and no crew.
        $green = $this->create($farhan, 'Greenline Bikes', 'Booth', 'Mahin Khan', '01911100009', 20000, 'Bike rental offers', 'Space for 3 bikes', false, ['2026-12-08']);
        $sponsors->finalizeDeal($green, $farhan);
        $approvals->claimSponsor($green, $ayon);
        $this->approveOffice($green, Office::StudentAffairs, $ayon);
        $this->approveOffice($green, Office::OpsManagement, $ayon);
        $this->setSpots($green, BoothLocation::NacBack, $imran);

        // 10. Arcadia Books: cancelled.
        $arcadia = $this->create($rafi, 'Arcadia Books', 'Booth', 'Lamia Chowdhury', '01911100010', null, 'Book stall', null, false, []);
        $sponsors->cancelDeal($arcadia, $rafi);
        $sponsors->addNote($arcadia, 'Budget cut on their side.', null, $rafi);
    }

    // Seven members from the plan, plus one more for each team (three each; two Coordinators).
    private function makeMembers(): void
    {
        $members = [
            ['rafi', 'Rafi Hasan', Team::Corporate],
            ['mehjabin', 'Mehjabin Sultana', Team::Corporate],
            ['farhan', 'Farhan Chowdhury', Team::Corporate],
            ['tasnim', 'Tasnim Rahman', Team::Admin],
            ['ayon', 'Ayon Das', Team::Admin],
            ['nadia', 'Nadia Karim', Team::Admin],
            ['imran', 'Imran Kabir', Team::Provision],
            ['nusrat', 'Nusrat Jahan', Team::Provision],
            ['rakib', 'Rakib Hasan', Team::Provision],
            ['sabbir', 'Sabbir Ahmed', Team::Coordinator],
            ['anika', 'Anika Tabassum', Team::Coordinator],
        ];

        foreach ($members as $n => [$key, $name, $team]) {
            // The factory sets the password to "password" and verifies the email.
            $this->users[$key] = User::factory()->create([
                'name' => $name,
                'email' => $key.'@captrack.test',
                'team' => $team,
                'phone' => '017110000'.str_pad((string) ($n + 1), 2, '0', STR_PAD_LEFT),
            ]);
        }
    }

    // The Actor for one member, found by first name.
    private function actor(string $key): Actor
    {
        return Actor::fromUser($this->users[$key]);
    }

    // Creates a sponsor with the Builder, the same way the Corporate screen does.
    private function create(Actor $by, string $name, string $type, string $rep, string $phone, ?float $amount, string $items, ?string $setup, bool $power, array $days): int
    {
        $builder = (new SponsorBuilder)
            ->name($name)
            ->type($type)
            ->contact($rep, $phone, strtolower(str_replace(' ', '', $name)).'@example.com')
            ->items($items)
            ->needsElectricity($power);

        // "No amount yet" is saved as 0, because the column cannot be empty.
        $builder->amount($amount ?? 0);

        $data = $builder->build();
        $data['setup_needs'] = $setup ?? '';
        $data['representative'] = ['name' => $rep, 'phone' => $phone];
        $data['event_dates'] = $days;

        return Services::sponsors()->createSponsor($data, $by);
    }

    // Submit then approve one office's application.
    private function approveOffice(int $sponsorId, Office $office, Actor $admin): void
    {
        Services::approvals()->submitApproval($sponsorId, $office, null, $admin);
        Services::approvals()->decideApproval($sponsorId, $office, true, null, $admin);
    }

    // Issue the entry and exit pass for every event day.
    private function issueAllPasses(int $sponsorId, Actor $admin): void
    {
        foreach (Sponsor::findOrFail($sponsorId)->eventDays as $day) {
            Services::approvals()->markGatePass($sponsorId, $day->id, 'entry', $admin);
            Services::approvals()->markGatePass($sponsorId, $day->id, 'exit', $admin);
        }
    }

    // Give every event day the same spot.
    private function setSpots(int $sponsorId, BoothLocation $spot, Actor $by): void
    {
        foreach (Sponsor::findOrFail($sponsorId)->eventDays as $day) {
            Services::logistics()->setLocation($day->id, $spot, $by);
        }
    }

    // Backdating only: pretend the deal was finalized some days ago.
    private function backdateDeal(int $sponsorId, int $days): void
    {
        Sponsor::whereKey($sponsorId)->update(['finalized_at' => now()->subDays($days)]);
    }

    // Backdating only: pretend an application was submitted some days ago.
    private function backdateApproval(int $sponsorId, Office $office, int $days): void
    {
        Approval::where('sponsor_id', $sponsorId)
            ->where('office', $office->value)
            ->update(['submitted_on' => now()->subDays($days)->toDateString()]);
    }
}
