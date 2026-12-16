<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Notice;
use App\Patterns\Facade\StageTracker;
use App\Patterns\Observer\ActivityLogObserver;
use App\Patterns\Observer\MemberNotifier;
use App\Patterns\Observer\StageChangePublisher;
use App\Patterns\Proxy\AccessGuard;
use App\Patterns\Proxy\ApprovalService;
use App\Patterns\Proxy\ApprovalServiceInterface;
use App\Patterns\Proxy\ApprovalServiceProxy;
use App\Patterns\Proxy\LogisticsService;
use App\Patterns\Proxy\LogisticsServiceInterface;
use App\Patterns\Proxy\LogisticsServiceProxy;
use App\Patterns\Proxy\MemberService;
use App\Patterns\Proxy\MemberServiceInterface;
use App\Patterns\Proxy\MemberServiceProxy;
use App\Patterns\Proxy\SponsorService;
use App\Patterns\Proxy\SponsorServiceInterface;
use App\Patterns\Proxy\SponsorServiceProxy;
use App\Patterns\Singleton\ActivityLogger;
use Closure;

// This is the only file that knows about the database tables AND the pattern
// classes at the same time. The patterns stay database-free; here we hand them
// small functions that do the saving.

/**
 * Connects the patterns and gives screens the permission-checking proxies.
 * Screens call this class instead of building the services themselves.
 */
final class Services
{
    /** Build and return the proxy for corporate sponsor actions. */
    public static function sponsors(): SponsorServiceInterface
    {
        $logger = self::logger();
        $publisher = self::publisher($logger);
        $real = new SponsorService(new StageAdvancer(new StageTracker, $publisher), $publisher, $logger);

        return new SponsorServiceProxy($real, $logger);
    }

    /** Build and return the proxy for Admin approval and gate-pass actions. */
    public static function approvals(): ApprovalServiceInterface
    {
        $logger = self::logger();
        $publisher = self::publisher($logger);
        $real = new ApprovalService(new StageAdvancer(new StageTracker, $publisher), $logger, self::teller());

        return new ApprovalServiceProxy($real, new AccessGuard($logger));
    }

    /** Build and return the proxy for Provision setup and gate actions. */
    public static function logistics(): LogisticsServiceInterface
    {
        $logger = self::logger();
        $publisher = self::publisher($logger);
        $real = new LogisticsService(new StageAdvancer(new StageTracker, $publisher), $logger);

        return new LogisticsServiceProxy($real, new AccessGuard($logger));
    }

    /** Build and return the proxy for the Coordinator's Members screen. */
    public static function members(): MemberServiceInterface
    {
        $logger = self::logger();

        return new MemberServiceProxy(new MemberService($logger), new AccessGuard($logger));
    }

    /** Connect the Singleton logger to the activity_logs table. */
    private static function logger(): ActivityLogger
    {
        $logger = ActivityLogger::getInstance();
        $logger->setWriter(fn (array $entry) => ActivityLog::create([
            'sponsor_id' => $entry['sponsorId'],
            'user_id' => $entry['userId'],
            'action' => $entry['action'],
            'details' => $entry['details'],
        ]));

        return $logger;
    }

    /** Attach the activity and notice observers to a stage-change publisher. */
    private static function publisher(ActivityLogger $logger): StageChangePublisher
    {
        $publisher = new StageChangePublisher;
        $publisher->attach(new ActivityLogObserver($logger));
        $publisher->attach(new MemberNotifier(self::teller()));

        return $publisher;
    }

    /** Make a small callback that stores notices for a team. */
    private static function teller(): Closure
    {
        return fn (string $team, int $sponsorId, string $message) => Notice::create([
            'team' => $team,
            'sponsor_id' => $sponsorId,
            'message' => $message,
        ]);
    }
}
