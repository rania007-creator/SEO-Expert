<?php

declare(strict_types=1);

namespace Tests\Unit\Competitors;

use App\Services\Competitors\ClusterBuilder;
use App\Services\Competitors\TopicExtractor;
use Tests\TestCase;

class TopicExtractorTest extends TestCase
{
    public function test_title_terms_outweigh_body_terms_and_stop_words_are_dropped(): void
    {
        $terms = (new TopicExtractor)->terms('Trail Shoe Grip', [['level' => 2, 'text' => 'Rubber compounds']], null, 'The grip of a shoe and the rubber on it');

        $this->assertArrayNotHasKey('the', $terms);
        $this->assertArrayNotHasKey('and', $terms);
        $this->assertGreaterThan($terms['rubber'], $terms['grip']);
        $this->assertArrayHasKey('trail shoe', $terms);      // bigram of consecutive meaningful words
        $this->assertArrayHasKey('shoe grip', $terms);
    }

    public function test_plurals_are_one_term_and_punctuation_ends_a_phrase(): void
    {
        $terms = (new TopicExtractor)->terms('Running shoes, plans | Brand', [], null, null);

        $this->assertArrayHasKey('shoe', $terms);
        $this->assertArrayNotHasKey('shoes', $terms);
        $this->assertArrayNotHasKey('shoe plan', $terms);    // the comma separates "shoes" and "plans"
        $this->assertArrayHasKey('running shoe', $terms);
    }

    public function test_limit_keeps_the_strongest_terms(): void
    {
        $terms = (new TopicExtractor)->terms('alpha beta gamma delta epsilon', [], null, null, null, 3);

        $this->assertCount(3, $terms);
    }

    public function test_cosine_of_identical_and_disjoint_vectors(): void
    {
        $x = new TopicExtractor;
        $a = $x->tfidf(['a' => ['trail' => 2.0, 'grip' => 1.0], 'b' => ['trail' => 2.0, 'grip' => 1.0], 'c' => ['pasta' => 3.0]]);

        $this->assertEqualsWithDelta(1.0, TopicExtractor::cosine($a['a'], $a['b']), 0.0001);
        $this->assertSame(0.0, TopicExtractor::cosine($a['a'], $a['c']));
        $this->assertSame(0.0, TopicExtractor::cosine([], $a['a']));
    }

    public function test_cluster_builder_groups_by_shared_term_deterministically(): void
    {
        $items = ['k:1' => ['trail', 'shoe'], 'k:2' => ['trail', 'grip'], 'c:3' => ['trail', 'pole'], 'k:4' => ['marathon', 'plan'], 'c:5' => ['marathon', 'taper'], 'k:6' => ['pasta']];
        $out = (new ClusterBuilder)->build($items);

        $this->assertSame(['trail', 'marathon'], array_column($out['clusters'], 'key'));
        $this->assertSame('trail', $out['assignment']['k:1']);
        $this->assertSame('marathon', $out['assignment']['c:5']);
        $this->assertArrayNotHasKey('k:6', $out['assignment']);           // a single gap makes no cluster
        $this->assertSame($out, (new ClusterBuilder)->build($items));
    }
}
