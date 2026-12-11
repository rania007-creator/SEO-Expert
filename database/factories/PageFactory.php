<?php

namespace Database\Factories;

use App\Models\Crawl;
use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Page> */
class PageFactory extends Factory
{
    protected $model = Page::class;

    public function definition(): array
    {
        $url = 'https://example.com/'.Str::slug(fake()->unique()->words(3, true));

        return [
            'crawl_id' => Crawl::factory(),
            'project_id' => fn (array $a) => Crawl::find($a['crawl_id'])->project_id,
            'url' => $url,
            'url_hash' => sha1($url),
            'normalized_url' => $url,
            'status_code' => 200,
            'content_type' => 'text/html; charset=utf-8',
            'response_time_ms' => 120,
            'size_bytes' => 2048,
            'depth' => 1,
            // Clean by default for the on-page rules (title 30-60 and description 70-160 characters, one H1, enough words and links).
            'title' => 'Audit test page number '.fake()->unique()->numerify('########'),
            'meta_description' => 'A description of the audit test page, long enough to pass the length check: '.fake()->unique()->numerify('########'),
            'h1_count' => 1,
            'h1' => [fake()->sentence(3)],
            'is_indexable' => true,
            'word_count' => 450,
            'inbound_links' => 5,
            'schema_types' => ['WebPage'],
            'content_hash' => sha1(fake()->text()),
            'has_viewport' => true,
            'fetched_at' => now(),
        ];
    }

    public function forCrawl(Crawl $crawl): static
    {
        return $this->state(fn () => ['crawl_id' => $crawl->id, 'project_id' => $crawl->project_id]);
    }

    public function withUrl(string $url): static
    {
        return $this->state(fn () => ['url' => $url, 'normalized_url' => $url, 'url_hash' => sha1($url)]);
    }
}
