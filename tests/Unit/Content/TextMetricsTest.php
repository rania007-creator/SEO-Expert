<?php

namespace Tests\Unit\Content;

use App\Services\Content\TextMetrics;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TextMetricsTest extends TestCase
{
    public static function wordCases(): array
    {
        return [
            'english' => ['The quick brown fox.', 4],
            'empty' => ['', 0],
            'only punctuation' => ['... !!! ???', 0],
            'numbers count' => ['In 2026 we grew 40%', 5],
            'apostrophe and hyphen stay in the word' => ["Don't use a well-known trick", 5],
            'urdu' => ['یہ ایک آزمائشی جملہ ہے', 5],
            'arabic' => ['مرحبا بكم في موقعنا', 4],
            'accents' => ['Café señor naïve', 3],
            'extra whitespace' => ["  many \n\n spaces\t here  ", 3],
        ];
    }

    #[DataProvider('wordCases')]
    public function test_word_count_works_for_every_script(string $text, int $expected): void
    {
        $this->assertSame($expected, TextMetrics::wordCount($text));
    }

    public function test_cjk_text_is_counted_by_runs_of_letters(): void
    {
        // CJK has no spaces: a run of characters is one "word" (documented limitation); the count must not be 0 or crash.
        $this->assertSame(2, TextMetrics::wordCount('我们的服务 很好'));
        $this->assertSame(['我们的服务', '很好'], TextMetrics::words('我们的服务 很好'));
    }

    public function test_words_are_lower_cased_with_multibyte_functions(): void
    {
        $this->assertSame(['ÉCOLE', 'straße'] === [] ? [] : ['école', 'straße'], TextMetrics::words('ÉCOLE Straße'));
    }

    public function test_flesch_reading_ease_of_easy_and_hard_text(): void
    {
        $easy = TextMetrics::fleschReadingEase('The cat sat on the mat. The dog ran to the man. We like to play.');
        $hard = TextMetrics::fleschReadingEase('Notwithstanding considerable organisational complexity, institutional representatives characteristically demonstrated extraordinary interdepartmental collaboration.');

        $this->assertGreaterThan(90, $easy);
        $this->assertLessThan(0, $hard);
        $this->assertNull(TextMetrics::fleschReadingEase(''));
    }

    public function test_flesch_matches_a_hand_calculation(): void
    {
        // "The cat sat." = 3 words, 1 sentence, 3 syllables: 206.835 - 1.015 x 3 - 84.6 x 1 = 119.19 -> 119
        $this->assertSame(119, TextMetrics::fleschReadingEase('The cat sat.'));
    }

    public static function syllableCases(): array
    {
        return [['cat', 1], ['water', 2], ['table', 2], ['make', 1], ['optimisation', 5], ['a', 1], ['rhythm', 1], ['beautiful', 3]];
    }

    #[DataProvider('syllableCases')]
    public function test_syllable_heuristic(string $word, int $expected): void
    {
        $this->assertSame($expected, TextMetrics::syllables($word));
    }

    public function test_english_detection_uses_the_language_tag_first_then_common_words(): void
    {
        $this->assertTrue(TextMetrics::isEnglish('en', 'anything'));
        $this->assertTrue(TextMetrics::isEnglish('en-GB', 'anything'));
        $this->assertFalse(TextMetrics::isEnglish('ur', 'the and of to is in that for with are'));
        $this->assertFalse(TextMetrics::isEnglish('fr-FR', 'bonjour'));
        $this->assertTrue(TextMetrics::isEnglish(null, 'This is the page that is for the people and the team with the plan'));
        $this->assertFalse(TextMetrics::isEnglish(null, 'یہ ایک آزمائشی جملہ ہے'));
    }
}
