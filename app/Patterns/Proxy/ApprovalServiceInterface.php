<?php

namespace App\Patterns\Proxy;

use App\Enums\Office;
use App\Patterns\Support\Actor;

/** What the Admin screens can ask for from the real service or its proxy. */
interface ApprovalServiceInterface
{
    /** An Admin member takes responsibility for a finalized sponsor. */
    public function claimSponsor(int $sponsorId, Actor $actor): void;

    /** The Coordinator assigns a sponsor to a chosen Admin member. */
    public function assignSponsor(int $sponsorId, int $adminUserId, Actor $actor): void;

    /** Record that an application was sent to Student Affairs or O&M. */
    public function submitApproval(int $sponsorId, Office $office, ?string $reference, Actor $actor): void;

    /** Record the office's answer, with a reason when it rejects the application. */
    public function decideApproval(int $sponsorId, Office $office, bool $approved, ?string $remarks, Actor $actor): void;

    /** Mark one event day's entry or exit pass as issued. */
    public function markGatePass(int $sponsorId, int $eventDayId, string $kind, Actor $actor): void;

    /** Mark an unread Admin notice as read. */
    public function markNoticeAsRead(int $noticeId, Actor $actor): void;
}
