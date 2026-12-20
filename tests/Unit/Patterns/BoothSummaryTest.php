<?php

namespace Tests\Unit\Patterns;

use App\Enums\Stage;
use App\Patterns\Adapter\ArraySponsorData;
use App\Services\BoothSummary;
use PHPUnit\Framework\TestCase;

// BoothSummary reads sponsors only through SponsorData, so these tests need no database.
class BoothSummaryTest extends TestCase
{
    private function sponsor(array $data): ArraySponsorData
    {
        return new ArraySponsorData($data);
    }

    public function test_corporate_is_negotiating_until_the_deal_is_finalized(): void
    {
        $this->assertSame('Negotiating', BoothSummary::corporate($this->sponsor([])));
        $this->assertSame('Done', BoothSummary::corporate($this->sponsor(['deal_finalized' => true])));
        $this->assertSame('Cancelled', BoothSummary::corporate($this->sponsor(['stage' => Stage::Cancelled])));
    }

    public function test_admin_is_unclaimed_until_someone_takes_the_sponsor(): void
    {
        $sponsor = $this->sponsor(['deal_finalized' => true, 'stage' => Stage::Approval]);

        $this->assertSame('Unclaimed', BoothSummary::admin($sponsor, false));
        $this->assertSame('Student Affairs', BoothSummary::admin($sponsor, true));
    }

    public function test_admin_shows_the_first_open_approval(): void
    {
        $base = ['deal_finalized' => true, 'stage' => Stage::Logistics];

        $this->assertSame('O&M', BoothSummary::admin($this->sponsor($base + [
            'approvals' => ['student_affairs' => 'approved'],
        ]), true));

        $this->assertSame('Gate pass', BoothSummary::admin($this->sponsor($base + [
            'approvals' => ['student_affairs' => 'approved', 'ops_management' => 'approved'],
        ]), true));

        $this->assertSame('Done', BoothSummary::admin($this->sponsor($base + [
            'approvals' => ['student_affairs' => 'approved', 'ops_management' => 'approved', 'security_gate_pass' => 'approved'],
        ]), true));
    }

    public function test_admin_has_nothing_to_do_before_the_deal_is_finalized(): void
    {
        $this->assertSame('–', BoothSummary::admin($this->sponsor([]), false));
    }

    public function test_provision_waits_for_student_affairs(): void
    {
        $this->assertSame('–', BoothSummary::provision($this->sponsor(['stage' => Stage::Approval]), false));
    }

    public function test_provision_shows_no_crew_planning_or_set_up(): void
    {
        $logistics = ['stage' => Stage::Logistics];

        $this->assertSame('No crew', BoothSummary::provision($this->sponsor($logistics), false));
        $this->assertSame('Planning', BoothSummary::provision($this->sponsor($logistics), true));
        $this->assertSame('Set up', BoothSummary::provision($this->sponsor($logistics + ['setup_arranged' => true]), true));
    }

    public function test_overall_uses_the_stage_name_with_two_special_cases(): void
    {
        $this->assertSame('In negotiation', BoothSummary::overall($this->sponsor([]), false));
        $this->assertSame('Waiting for Admin', BoothSummary::overall($this->sponsor(['stage' => Stage::Approval]), false));
        $this->assertSame('Approvals', BoothSummary::overall($this->sponsor(['stage' => Stage::Approval]), true));
        $this->assertSame('Ready', BoothSummary::overall($this->sponsor(['stage' => Stage::Ready]), true));
    }
}
