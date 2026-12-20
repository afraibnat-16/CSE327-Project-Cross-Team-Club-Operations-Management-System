<?php

namespace App\Patterns\Proxy;

use App\Enums\Team;
use App\Patterns\Support\Actor;

/** What the Members screen can ask for. The real service and its proxy both offer exactly these. */
interface MemberServiceInterface
{
    /** Add a new member and return the new member's id. */
    public function addMember(string $name, string $email, string $password, Team $team, ?string $phone, Actor $actor): int;

    /** Change a member's name, phone and team. */
    public function updateMember(int $userId, string $name, ?string $phone, Team $team, Actor $actor): void;

    /** Switch a member off (cannot log in) or back on. */
    public function setActive(int $userId, bool $active, Actor $actor): void;
}
