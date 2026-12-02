<?php

declare(strict_types=1);

namespace App\Enums;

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

    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
