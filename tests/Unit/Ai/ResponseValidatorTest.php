<?php

declare(strict_types=1);

namespace Tests\Unit\Ai;

use App\Services\Ai\ResponseValidator;
use PHPUnit\Framework\TestCase;

class ResponseValidatorTest extends TestCase
{
    private const FACTS = ['rule_code' => 'META_MISSING', 'pages_affected' => 14, 'ctr' => '1.9%', 'site' => 'shop.example.com', 'examples' => ['https://shop.example.com/products/a — no description']];

    private const ALLOWED = ['meta_description_update', 'manual_task'];

    private function reply(array $o = []): array
    {
        return $o + [
            'problem' => 'Fourteen pages have no description.', 'evidence' => [['type' => 'metric', 'ref' => 'pages_affected', 'value' => 14]], 'impact' => 'Better snippets.', 'recommendation' => 'Write descriptions.',
            'steps' => ['Open the page.', 'Write 120 to 155 characters.'], 'risk' => 'low', 'automation_level' => 'assisted', 'priority' => 'high', 'difficulty' => 'easy', 'confidence' => 0.8,
            'action_type' => 'meta_description_update', 'suggested_value' => null, 'search_intent' => null,
        ];
    }

    private function check(array $reply, array $allowed = self::ALLOWED): array
    {
        return (new ResponseValidator)->recommendation($reply, self::FACTS, $allowed);
    }

    public function test_valid_answer_passes_and_extra_keys_are_ignored(): void
    {
        $r = $this->check($this->reply(['surprise' => 'ignored']));

        $this->assertSame([], $r['errors']);
        $this->assertArrayNotHasKey('surprise', $r['data']);
        $this->assertSame(0.8, $r['data']['confidence']);
    }

    public function test_decode_handles_code_fences_surrounding_text_and_garbage(): void
    {
        $v = new ResponseValidator;

        $this->assertSame(['a' => 1], $v->decode("```json\n{\"a\":1}\n```"));
        $this->assertSame(['a' => 1], $v->decode('Sure! {"a":1} Hope this helps.'));
        $this->assertNull($v->decode('not json at all'));
        $this->assertNull($v->decode('[1,2,3]'));
        $this->assertSame(['The answer was not a valid JSON object.'], $v->recommendation(null, [], [])['errors']);
    }

    public function test_missing_key_wrong_enum_and_bad_confidence_are_reported(): void
    {
        $r = $this->check(array_diff_key($this->reply(['priority' => 'urgent', 'confidence' => 'high']), ['recommendation' => 1]));

        $this->assertContains('recommendation must be a non-empty string.', $r['errors']);
        $this->assertContains('priority must be one of: critical, high, medium, low.', $r['errors']);
        $this->assertContains('confidence must be a number between 0 and 1.', $r['errors']);
    }

    public function test_confidence_out_of_range_is_clamped(): void
    {
        $this->assertSame(1.0, $this->check($this->reply(['confidence' => 7]))['data']['confidence']);
        $this->assertSame(0.0, $this->check($this->reply(['confidence' => -3]))['data']['confidence']);
    }

    public function test_hallucinated_numbers_are_rejected_everywhere(): void
    {
        $inEvidence = $this->check($this->reply(['evidence' => [['type' => 'metric', 'ref' => 'pages_affected', 'value' => 99]]]));
        $inProse = $this->check($this->reply(['impact' => 'This lifts clicks by 47% in a month.']));
        $allowed = $this->check($this->reply(['impact' => 'Fourteen pages and a CTR of 1.9% today. Do this in 3 steps.']));

        $this->assertNotSame([], $inEvidence['errors']);
        $this->assertContains('The number 47 does not appear in the supplied facts.', $inProse['errors']);
        $this->assertSame([], $allowed['errors']);
    }

    public function test_evidence_must_match_supplied_facts(): void
    {
        $r = $this->check($this->reply(['evidence' => [['type' => 'rule', 'ref' => 'x', 'value' => 'SOMETHING_ELSE'], ['type' => 'bogus', 'ref' => 'x', 'value' => 1]]]));

        $this->assertStringContainsString('does not match the supplied facts', implode(' ', $r['errors']));
        $this->assertStringContainsString('needs type', implode(' ', $r['errors']));
    }

    public function test_invented_urls_and_domains_are_rejected_but_supplied_ones_pass(): void
    {
        $bad = $this->check($this->reply(['recommendation' => 'Copy the text from https://evil.test/page and visit competitor.com.']));
        $good = $this->check($this->reply(['recommendation' => 'Edit https://shop.example.com/products/a and check shop.example.com.']));

        $this->assertStringContainsString('evil.test', implode(' ', $bad['errors']));
        $this->assertStringContainsString('competitor.com', implode(' ', $bad['errors']));
        $this->assertSame([], $good['errors']);
    }

    public function test_html_is_stripped_from_text(): void
    {
        $r = $this->check($this->reply(['problem' => 'Pages have <script>alert(1)</script><b>no</b> description.']));

        $this->assertSame('Pages have alert(1)no description.', $r['data']['problem']);
    }

    public function test_action_type_must_be_allowed_and_suggested_value_respects_its_length_limit(): void
    {
        $notAllowed = $this->check($this->reply(['action_type' => 'page_delete']));
        $tooLong = $this->check($this->reply(['suggested_value' => str_repeat('a', 170)]));
        $ok = $this->check($this->reply(['suggested_value' => str_repeat('a', 150)]));

        $this->assertStringContainsString('action_type must be null or one of', implode(' ', $notAllowed['errors']));
        $this->assertStringContainsString('suggested_value is 170 characters; the limit for meta_description_update is 160', implode(' ', $tooLong['errors']));
        $this->assertSame([], $ok['errors']);
    }

    public function test_brief_checks_title_meta_outline_faqs_and_link_pool(): void
    {
        $pool = [['url' => '/guides/a', 'title' => 'Guide A']];
        $brief = ['title' => 'Trail Shoes: The Complete Guide', 'meta' => str_repeat('Good description. ', 6), 'h1' => 'Trail shoes', 'outline' => [['h2' => 'A', 'points' => ['x']], ['h2' => 'B', 'points' => ['y']], ['h2' => 'C', 'points' => ['z']]],
            'faqs' => ['What?', 'Why?', 'How?'], 'links' => [['url' => '/guides/a', 'title' => 'ignored']]];
        $v = new ResponseValidator;

        $ok = $v->brief($brief, ['link_candidates' => ['/guides/a | Guide A']], 'trail shoes', $pool);
        $this->assertSame([], $ok['errors']);
        $this->assertSame([['url' => '/guides/a', 'title' => 'Guide A']], $ok['data']['links']);

        $bad = $v->brief(['title' => str_repeat('x', 70), 'meta' => 'short', 'links' => [['url' => '/invented', 'title' => 'x']]] + $brief, [], 'trail shoes', $pool);
        $joined = implode(' ', $bad['errors']);
        $this->assertStringContainsString('must be 60 or fewer', $joined);
        $this->assertStringContainsString('must contain the keyword', $joined);
        $this->assertStringContainsString('must be 70 to 160', $joined);
        $this->assertStringContainsString('"/invented" is not one', $joined);
    }

    public function test_intent_labels_keep_only_known_keywords_and_valid_intents(): void
    {
        $r = (new ResponseValidator)->intents(['labels' => [
            ['keyword' => 'Buy Shoes', 'intent' => 'transactional', 'confidence' => 0.9, 'reason' => 'Buy.'],
            ['keyword' => 'unknown kw', 'intent' => 'commercial', 'confidence' => 0.9],
            ['keyword' => 'trail shoes', 'intent' => 'shopping', 'confidence' => 0.9],
            ['keyword' => 'shoe care', 'intent' => 'informational', 'confidence' => 85, 'reason' => '<b>How-to</b>'],
        ]], ['buy shoes', 'trail shoes', 'shoe care']);

        $this->assertSame(['buy shoes', 'shoe care'], array_keys($r));
        $this->assertSame(90, $r['buy shoes']['confidence']);
        $this->assertSame(85, $r['shoe care']['confidence']);
        $this->assertSame('How-to', $r['shoe care']['reason']);
    }
}
