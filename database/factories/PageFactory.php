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
            'title' => fake()->sentence(5),
            'meta_description' => fake()->sentence(14),
            'h1_count' => 1,
            'h1' => [fake()->sentence(3)],
            'is_indexable' => true,
            'word_count' => 450,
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
