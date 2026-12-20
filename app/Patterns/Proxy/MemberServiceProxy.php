<?php

namespace App\Patterns\Proxy;

use App\Enums\Team;
use App\Patterns\Support\Actor;

/** Proxy for the Members service: only the Coordinator may manage members. */
final class MemberServiceProxy implements MemberServiceInterface
{
    private const ALLOWED = [Team::Coordinator];

    public function __construct(
        private MemberServiceInterface $real,
        private AccessGuard $guard,
    ) {}

    /** Check the team, then add the member. */
    public function addMember(string $name, string $email, string $password, Team $team, ?string $phone, Actor $actor): int
    {
        $this->guard->check(self::ALLOWED, 'addMember', $actor);

        return $this->real->addMember($name, $email, $password, $team, $phone, $actor);
    }

    /** Check the team, then update the member. */
    public function updateMember(int $userId, string $name, ?string $phone, Team $team, Actor $actor): void
    {
        $this->guard->check(self::ALLOWED, 'updateMember', $actor);
        $this->real->updateMember($userId, $name, $phone, $team, $actor);
    }

    /** Check the team, then switch the member on or off. */
    public function setActive(int $userId, bool $active, Actor $actor): void
    {
        $this->guard->check(self::ALLOWED, 'setActive', $actor);
        $this->real->setActive($userId, $active, $actor);
    }
}
