<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Enums\ActionType;
use App\Models\Page;
use App\Models\Project;
use App\Services\Actions\ProposedValues;
use Tests\TestCase;

/** Rule-based proposals: safe values from the page's own text, otherwise none and a reason. */
class ProposedValuesTest extends TestCase
{
    private function page(array $a): Page
    {
        return (new Page)->forceFill($a + ['url' => 'https://shop.test/p', 'status_code' => 200, 'is_indexable' => true]);
    }

    private function make(ActionType $t, ?string $rule, ?Page $p): array
    {
        return (new ProposedValues)->for($t, $rule, $p, (new Project)->forceFill(['name' => 'Shop']));
    }

    public function test_a_long_title_is_shortened_at_a_separator_without_inventing_words(): void
    {
        $r = $this->make(ActionType::MetaTitleUpdate, 'TITLE_TOO_LONG', $this->page(['title' => 'Trail Running Shoes for Men and Women | Buy Online | Free Delivery | Example Shop Official Store']));
        $this->assertSame('Trail Running Shoes for Men and Women | Buy Online', $r['value']);
        $this->assertLessThanOrEqual(60, mb_strlen($r['value']));
        $this->assertStringContainsString('not a verified value', $r['note']);
    }

    public function test_a_missing_title_is_built_from_the_h1_and_brand_only_when_it_fits(): void
    {
        $this->assertSame('Winter Jackets | Shop', $this->make(ActionType::MetaTitleUpdate, 'TITLE_MISSING', $this->page(['h1' => ['Winter Jackets']]))['value']);
        $this->assertNull($this->make(ActionType::MetaTitleUpdate, 'TITLE_MISSING', $this->page(['h1' => []]))['value']);
    }

    public function test_a_description_comes_from_the_page_text_and_never_ends_mid_word(): void
    {
        $text = 'Our winter jackets keep you warm and dry on the trail and in the city, with taped seams, a hood that fits over a helmet and free returns for thirty days after you buy.';
        $r = $this->make(ActionType::MetaDescriptionUpdate, 'META_MISSING', $this->page(['intro_text' => $text]));
        $this->assertLessThanOrEqual(155, mb_strlen($r['value']));
        $this->assertStringStartsWith('Our winter jackets keep you warm', $r['value']);
        $this->assertStringContainsString($r['value'], $text);
        $this->assertSame(' ', substr($text, strlen($r['value']), 1));   // cut at a word boundary
        $this->assertNull($this->make(ActionType::MetaDescriptionUpdate, 'META_MISSING', $this->page(['intro_text' => 'Too short.']))['value']);
    }

    public function test_only_safe_canonicals_are_proposed(): void
    {
        $this->assertSame('https://shop.test/p', $this->make(ActionType::CanonicalUpdate, 'CANONICAL_MISSING', $this->page([]))['value']);
        $this->assertNull($this->make(ActionType::CanonicalUpdate, 'CANONICAL_MISSING', $this->page(['status_code' => 404]))['value']);
        $this->assertNull($this->make(ActionType::CanonicalUpdate, 'CANONICAL_TO_OTHER_URL', $this->page([]))['value']);
    }

    public function test_unsafe_types_give_no_value_and_a_reason(): void
    {
        foreach ([[ActionType::ImageAltUpdate, 'IMG_ALT_MISSING'], [ActionType::RedirectCreate, 'HTTP_4XX'], [ActionType::InternalLinkAdd, 'ORPHAN_PAGE'], [ActionType::MetaTitleUpdate, 'TITLE_DUPLICATE']] as [$t, $rule]) {
            $r = $this->make($t, $rule, $this->page(['title' => 'x', 'h1' => ['y']]));
            $this->assertNull($r['value'], $rule);
            $this->assertNotSame('', $r['note']);
        }
        $this->assertStringContainsString('not found in the crawl', $this->make(ActionType::MetaTitleUpdate, 'TITLE_MISSING', null)['note']);
    }

    public function test_a_value_equal_to_the_current_one_is_not_a_proposal(): void
    {
        $this->assertNull($this->make(ActionType::MetaTitleUpdate, 'TITLE_TOO_LONG', $this->page(['title' => 'Short enough title']))['value']);
    }
}
