<?php

declare(strict_types=1);

namespace App\Enums;

enum IntegrationProvider: string
{
    case GoogleSearchConsole = 'google_search_console';
    case GoogleAnalytics = 'google_analytics';
    case Wordpress = 'wordpress';
    case CustomApi = 'custom_api';
    case Llm = 'llm';
    case Semrush = 'semrush';
    case Ahrefs = 'ahrefs';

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
