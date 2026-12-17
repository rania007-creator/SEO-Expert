<?php

declare(strict_types=1);

namespace App\Support;

/** ISO 3166-1 alpha-3 codes (as Search Console reports them) to English names. Unknown codes are shown as the code. */
final class Countries
{
    private const NAMES = [
        'USA' => 'United States', 'GBR' => 'United Kingdom', 'CAN' => 'Canada', 'AUS' => 'Australia', 'DEU' => 'Germany', 'FRA' => 'France',
        'IND' => 'India', 'PAK' => 'Pakistan', 'BGD' => 'Bangladesh', 'LKA' => 'Sri Lanka', 'NPL' => 'Nepal', 'CHN' => 'China', 'JPN' => 'Japan',
        'KOR' => 'South Korea', 'SGP' => 'Singapore', 'MYS' => 'Malaysia', 'IDN' => 'Indonesia', 'PHL' => 'Philippines', 'THA' => 'Thailand',
        'VNM' => 'Vietnam', 'ARE' => 'United Arab Emirates', 'SAU' => 'Saudi Arabia', 'QAT' => 'Qatar', 'KWT' => 'Kuwait', 'TUR' => 'Türkiye',
        'ISR' => 'Israel', 'EGY' => 'Egypt', 'ZAF' => 'South Africa', 'NGA' => 'Nigeria', 'KEN' => 'Kenya', 'GHA' => 'Ghana', 'MAR' => 'Morocco',
        'ESP' => 'Spain', 'ITA' => 'Italy', 'PRT' => 'Portugal', 'NLD' => 'Netherlands', 'BEL' => 'Belgium', 'CHE' => 'Switzerland', 'AUT' => 'Austria',
        'IRL' => 'Ireland', 'SWE' => 'Sweden', 'NOR' => 'Norway', 'DNK' => 'Denmark', 'FIN' => 'Finland', 'POL' => 'Poland', 'CZE' => 'Czechia',
        'ROU' => 'Romania', 'HUN' => 'Hungary', 'GRC' => 'Greece', 'UKR' => 'Ukraine', 'RUS' => 'Russia', 'BRA' => 'Brazil', 'ARG' => 'Argentina',
        'CHL' => 'Chile', 'COL' => 'Colombia', 'PER' => 'Peru', 'MEX' => 'Mexico', 'NZL' => 'New Zealand', 'HKG' => 'Hong Kong', 'TWN' => 'Taiwan',
        'ZZZ' => 'Unknown region',
    ];

    public static function name(string $code): string
    {
        return self::NAMES[strtoupper($code)] ?? strtoupper($code);
    }
}
