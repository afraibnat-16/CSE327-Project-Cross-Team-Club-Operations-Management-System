<?php

namespace App\Patterns\Proxy;

use App\Enums\Team;
use App\Patterns\Singleton\ActivityLogger;
use App\Patterns\Support\Actor;

/**
 * Shared permission check for proxies. It logs an attempt and stops it when
 * the member's team is not allowed to perform the action.
 */
final class AccessGuard
{
    public function __construct(private ActivityLogger $logger) {}

    /** Check the allowed teams and log blocked attempts. @param Team[] $allowed */
    public function check(array $allowed, string $action, Actor $actor, ?int $sponsorId = null): void
    {
        if (in_array($actor->team, $allowed, true)) {
            return;
        }

        $this->logger->log($sponsorId, $actor->id, 'access_denied', $actor->team->value.' tried: '.$action);

        throw new AccessDenied('The '.$actor->team->value.' team cannot do this.');
    }
}
