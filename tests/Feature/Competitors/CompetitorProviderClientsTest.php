<?php

declare(strict_types=1);

namespace Tests\Feature\Competitors;

use App\Services\Keywords\Providers\AhrefsProvider;
use App\Services\Keywords\Providers\KeywordProviderException;
use App\Services\Keywords\Providers\SemrushProvider;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The `competitors()` call of the Semrush and Ahrefs clients (Http::fake only: not run against the live services). */
class CompetitorProviderClientsTest extends TestCase
{
    public function test_semrush_competitors_are_parsed(): void
    {
        Http::fake(['api.semrush.com/*' => Http::sequence()->push("Domain;Competitor Relevance;Common Keywords\nPeakMile.com;0.38;212\nhikehaven.net;0.27;158\n")->push('ERROR 50 :: NOTHING FOUND')->push('ERROR 132 :: API UNITS BALANCE IS ZERO')]);
        $s = new SemrushProvider('k');

        $this->assertSame([['domain' => 'peakmile.com', 'shared_keywords' => 212, 'overlap' => 38], ['domain' => 'hikehaven.net', 'shared_keywords' => 158, 'overlap' => 27]], $s->competitors('example.com', 'us'));
        $this->assertSame([], $s->competitors('example.com', 'us'));
        $this->expectException(KeywordProviderException::class);
        $s->competitors('example.com', 'us');
    }

    public function test_ahrefs_competitors_are_parsed(): void
    {
        Http::fake(['api.ahrefs.com/*' => Http::sequence()->push(['competitors' => [['competitor_domain' => 'PeakMile.com', 'keywords_common' => 50, 'keywords_target' => 200], ['competitor_domain' => 'x.net']]])->push([], 401)]);
        $a = new AhrefsProvider('k');

        $this->assertSame([['domain' => 'peakmile.com', 'shared_keywords' => 50, 'overlap' => 25], ['domain' => 'x.net', 'shared_keywords' => null, 'overlap' => null]], $a->competitors('example.com', 'us'));
        $this->expectException(KeywordProviderException::class);
        $a->competitors('example.com', 'us');
    }
}
