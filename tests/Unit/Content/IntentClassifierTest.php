<?php

namespace Tests\Unit\Content;

use App\Enums\SearchIntent;
use App\Services\Content\IntentClassifier;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IntentClassifierTest extends TestCase
{
    public static function phrases(): array
    {
        return [
            ['how to bake sourdough bread', 'informational'],
            ['what is a canonical tag', 'informational'],
            ['why is my site slow', 'informational'],
            ['beginner guide to seo', 'informational'],
            ['seo tutorial for beginners', 'informational'],
            ['content marketing tips', 'informational'],
            ['learn python programming', 'informational'],
            ['meaning of bounce rate', 'informational'],
            ['keyword research examples', 'informational'],
            ['what are backlinks', 'informational'],
            ['difference between http and https', 'informational'],
            ['ideas for a small business blog', 'informational'],
            ['seo audit checklist', 'informational'],
            ['how does google crawl a website', 'informational'],
            ['who invented the internet', 'informational'],
            ['when to use a 301 redirect', 'informational'],
            ['best seo tools', 'commercial'],
            ['top web hosting companies', 'commercial'],
            ['semrush vs ahrefs', 'commercial'],
            ['wordpress versus wix', 'commercial'],
            ['seo tool comparison', 'commercial'],
            ['compare crm software', 'commercial'],
            ['mailchimp alternatives', 'commercial'],
            ['best laptop reviews', 'commercial'],
            ['is ahrefs worth it', 'commercial'],
            ['hosting pricing plans', 'commercial'],
            ['recommended running shoes', 'commercial'],
            ['hosting review', 'commercial'],
            ['buy running shoes online', 'transactional'],
            ['order pizza', 'transactional'],
            ['purchase domain name', 'transactional'],
            ['discount code for hosting', 'transactional'],
            ['coupon for web design', 'transactional'],
            ['download seo report template', 'transactional'],
            ['subscribe to newsletter', 'transactional'],
            ['sign up for free trial', 'transactional'],
            ['get a quote for web design', 'transactional'],
            ['book a seo consultation', 'transactional'],
            ['hire a seo freelancer', 'transactional'],
            ['laptops for sale', 'transactional'],
            ['add to cart', 'transactional'],
            ['free shipping on orders', 'transactional'],
            ['facebook login', 'navigational'],
            ['gmail sign in', 'navigational'],
            ['acme official site', 'navigational'],
            ['paypal log in', 'navigational'],
            ['my account amazon', 'navigational'],
            ['company careers page', 'navigational'],
            ['customer service number', 'navigational'],
            ['contact us acme', 'navigational'],
            ['plumber near me', 'local'],
            ['coffee shop nearby', 'local'],
            ['pharmacy open now', 'local'],
            ['closest gas station', 'local'],
            ['dentist in my area', 'local'],
            ['local seo agency', 'local'],
            ['directions to the airport', 'local'],
        ];
    }

    #[DataProvider('phrases')]
    public function test_phrase_is_classified(string $phrase, string $intent): void
    {
        $this->assertSame(SearchIntent::from($intent), (new IntentClassifier)->classify($phrase), $phrase);
    }

    public static function unclear(): array
    {
        return [['seo'], ['red shoes'], ['blue'], ['apple'], ['guide review'], [''], ['   '], ['tips deals']];
    }

    #[DataProvider('unclear')]
    public function test_unclear_phrases_return_null(string $phrase): void
    {
        $this->assertNull((new IntentClassifier)->classify($phrase), $phrase);
    }

    public function test_it_is_deterministic_and_case_and_whitespace_insensitive(): void
    {
        $c = new IntentClassifier;

        $this->assertSame($c->classify('Best SEO Tools'), $c->classify("  best   seo\ttools "));
        $this->assertSame(SearchIntent::Commercial, $c->classify('BEST SEO TOOLS'));
    }

    public function test_phrases_match_whole_words_only(): void
    {
        // "buyer" must not count as "buy", "canvas" must not count as "vs"
        $this->assertNull((new IntentClassifier)->classify('buyer canvas'));
    }

    public function test_the_brand_makes_a_query_navigational(): void
    {
        $context = ['brand' => 'acme'];

        $this->assertSame(SearchIntent::Navigational, (new IntentClassifier)->classify('acme pricing page', $context));
        $this->assertSame(SearchIntent::Commercial, (new IntentClassifier)->classify('acme pricing page'));
    }

    public function test_a_place_name_makes_a_query_local_for_a_local_business_only(): void
    {
        $local = ['business_type' => 'local_business', 'locations' => ['Lahore']];

        $this->assertSame(SearchIntent::Local, (new IntentClassifier)->classify('web design lahore', $local));
        $this->assertNull((new IntentClassifier)->classify('web design lahore', ['business_type' => 'saas', 'locations' => ['Lahore']]));
        $this->assertNull((new IntentClassifier)->classify('web design lahore'));
    }

    public function test_non_latin_text_does_not_crash(): void
    {
        $this->assertNull((new IntentClassifier)->classify('ویب ڈیزائن کی خدمات'));
    }
}
