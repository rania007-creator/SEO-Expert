<?php

declare(strict_types=1);

namespace App\Enums;

/** Project alert types (Module 11). Each one is raised by one rule in App\Services\Monitoring\AlertRules. */
enum AlertType: string
{
    case TrafficDrop = 'traffic_drop';
    case RankingDrop = 'ranking_drop';
    case Errors404Spike = 'errors_404_spike';
    case Errors5XxSpike = 'errors_5xx_spike';
    case CrawlFailed = 'crawl_failed';
    case IntegrationError = 'integration_error';
    case VerificationLost = 'verification_lost';
    case ExecutionFailed = 'execution_failed';
    case ScoreDrop = 'score_drop';
    case NoindexDetected = 'noindex_detected';
    // Added by Module 11
    case RankingGain = 'ranking_gain';
    case NewOpportunity = 'new_opportunity';
    case NewTechnicalIssue = 'new_technical_issue';
    case VerificationFailed = 'verification_failed';
    case ActionReverted = 'action_reverted';

    public function label(): string
    {
        return match ($this) {
            self::TrafficDrop => 'Traffic drop',
            self::RankingDrop => 'Ranking drop',
            self::Errors404Spike => 'New 404 errors',
            self::Errors5XxSpike => 'New server errors',
            self::CrawlFailed => 'Crawl failed',
            self::IntegrationError => 'Integration problem',
            self::VerificationLost => 'Website verification lost',
            self::ExecutionFailed => 'Action failed',
            self::ScoreDrop => 'Health score drop',
            self::NoindexDetected => 'Page set to noindex',
            self::RankingGain => 'Ranking gain',
            self::NewOpportunity => 'New opportunity',
            self::NewTechnicalIssue => 'New technical issue',
            self::VerificationFailed => 'Change not visible on the website',
            self::ActionReverted => 'Change was reverted',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
