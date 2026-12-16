<?php

namespace App\Services;

use App\Models\Sponsor;
use App\Patterns\Adapter\EloquentSponsorAdapter;
use App\Patterns\Facade\StageTracker;
use App\Patterns\Observer\StageChange;
use App\Patterns\Observer\StageChangePublisher;
use App\Patterns\Support\Actor;

/**
 * Recomputes a sponsor's stage after any change. If the checks now allow the
 * next stage it moves there, tells the observers, and checks again, so a
 * sponsor can move through several stages in one go.
 */
final class StageAdvancer
{
    public function __construct(
        private StageTracker $tracker,
        private StageChangePublisher $publisher,
    ) {}

    public function refresh(Sponsor $sponsor, Actor $actor): void
    {
        do {
            $sponsor->load(['approvals', 'representatives', 'eventDays']);

            $from = $sponsor->stage;
            $to = $this->tracker->stageAfterChecks(new EloquentSponsorAdapter($sponsor));

            if ($to === $from) {
                return;
            }

            $sponsor->update(['stage' => $to]);

            // Tell every observer: the log, and the notices for the next team.
            $this->publisher->notify(
                new StageChange($sponsor->id, $sponsor->organization_name, $from, $to, $actor)
            );
        } while (true);
    }
}
