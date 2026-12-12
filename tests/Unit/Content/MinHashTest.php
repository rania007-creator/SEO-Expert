<?php

namespace Tests\Unit\Content;

use App\Services\Content\MinHash;
use Tests\TestCase;

class MinHashTest extends TestCase
{
    private function text(int $words, int $seed = 1): string
    {
        $vocab = ['alpha', 'bravo', 'charlie', 'delta', 'echo', 'foxtrot', 'golf', 'hotel', 'india', 'juliet', 'kilo', 'lima', 'mike', 'november', 'oscar', 'papa', 'quebec', 'romeo', 'sierra', 'tango'];
        mt_srand($seed);
        $out = [];
        for ($i = 0; $i < $words; $i++) {
            $out[] = $vocab[mt_rand(0, 19)].mt_rand(0, 9999);
        }

        return implode(' ', $out);
    }

    public function test_identical_text_has_similarity_one_and_a_stable_signature(): void
    {
        $a = MinHash::signature($this->text(300));

        $this->assertCount(MinHash::SIGNATURE_SIZE, $a);
        $this->assertSame($a, MinHash::signature($this->text(300)), 'deterministic');
        $this->assertSame(1.0, MinHash::similarity($a, MinHash::signature($this->text(300))));
    }

    public function test_a_small_change_stays_above_the_threshold_and_a_different_text_falls_far_below(): void
    {
        $base = $this->text(400);
        $words = explode(' ', $base);
        for ($i = 0; $i < count($words); $i += 40) {      // change 10 of 400 words: about 90% of the shingles survive
            $words[$i] = 'changed'.$i;
        }
        $near = MinHash::similarity(MinHash::signature($base), MinHash::signature(implode(' ', $words)));
        $other = MinHash::similarity(MinHash::signature($base), MinHash::signature($this->text(400, 99)));

        $this->assertGreaterThan(0.6, $near);
        $this->assertLessThan(0.1, $other);
    }

    public function test_half_overlapping_texts_estimate_about_one_third(): void
    {
        // Two texts sharing half of their words in order: shingle Jaccard = 1/3, the estimate must be near it.
        $shared = $this->text(300, 5);
        $a = $shared.' '.$this->text(300, 6);
        $b = $shared.' '.$this->text(300, 7);

        $this->assertEqualsWithDelta(0.33, MinHash::similarity(MinHash::signature($a), MinHash::signature($b)), 0.15);
    }

    public function test_empty_and_tiny_texts(): void
    {
        $this->assertNull(MinHash::signature(''));
        $this->assertNull(MinHash::signature('   ... ---  '));
        $this->assertCount(64, MinHash::signature('one'));
        $this->assertSame(0.0, MinHash::similarity(null, null));
        $this->assertSame(0.0, MinHash::similarity(MinHash::signature('one'), null));
        $this->assertSame(1.0, MinHash::similarity(MinHash::signature('one two'), MinHash::signature('one two')));
    }

    public function test_band_keys_make_similar_pages_collide_and_different_pages_not(): void
    {
        $base = $this->text(400);
        $words = explode(' ', $base);
        $words[10] = 'edited';
        $a = MinHash::bandKeys(MinHash::signature($base));
        $b = MinHash::bandKeys(MinHash::signature(implode(' ', $words)));
        $c = MinHash::bandKeys(MinHash::signature($this->text(400, 42)));

        $this->assertCount(MinHash::BANDS, $a);
        $this->assertNotEmpty(array_intersect($a, $b));
        $this->assertEmpty(array_intersect($a, $c));
    }

    public function test_unicode_text_works(): void
    {
        $urdu = 'یہ ایک آزمائشی جملہ ہے جو کئی الفاظ پر مشتمل ہے اور تکرار کے بغیر لکھا گیا ہے';

        $this->assertSame(1.0, MinHash::similarity(MinHash::signature($urdu), MinHash::signature($urdu)));
    }
}
