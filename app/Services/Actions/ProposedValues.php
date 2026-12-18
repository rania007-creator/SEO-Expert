<?php

declare(strict_types=1);

namespace App\Services\Actions;

use App\Enums\ActionType;
use App\Models\Page;
use App\Models\Project;

/**
 * Safe, rule-based proposals for when no AI answer exists (guide M9.3: "proposed_value from AI/fallback suggestion"). A value is built only from
 * the page's own crawled content and is always labelled as generated, never as verified; a person still reviews it and a manager still approves it.
 * Where a safe value cannot be made (a unique title, alt text for many images, link targets) it returns null and says why.
 *
 * @phpstan-type Proposal array{value: ?string, note: string}
 */
class ProposedValues
{
    public const GENERATED = 'Generated from the page\'s own content by a rule. It is a starting point, not a verified value: review and edit it before approving.';

    private const SEPARATORS = ['|', ' – ', ' — ', ' - ', ': '];

    /** @return Proposal */
    public function for(ActionType $type, ?string $rule, ?Page $page, Project $project): array
    {
        if ($page === null) {
            return $this->none(__('The page was not found in the crawl, so no value could be prepared. Write the value by hand.'));
        }
        $title = $this->clean($page->title);
        $h1 = $this->clean($page->h1[0] ?? null);

        $value = match (true) {
            $type === ActionType::MetaTitleUpdate && $rule === 'TITLE_TOO_LONG' && $title !== '' => $this->shortenTitle($title, 60),
            $type === ActionType::MetaTitleUpdate && $rule === 'TITLE_MISSING' && $h1 !== '' => $this->fitWithBrand($h1, (string) $project->name, 60),
            $type === ActionType::MetaDescriptionUpdate && in_array($rule, ['META_MISSING', 'META_TOO_SHORT'], true) => $this->describe($page),
            $type === ActionType::MetaDescriptionUpdate && $rule === 'META_TOO_LONG' => $this->cut($this->clean($page->meta_description), 155),
            $type === ActionType::HeadingUpdate && $rule === 'H1_MISSING' && $title !== '' => $this->stripBrand($title),
            $type === ActionType::CanonicalUpdate && $rule === 'CANONICAL_MISSING' => $this->selfCanonical($page),
            default => null,
        };
        if ($value === null || $value === '' || $value === $this->current($type, $page)) {
            return $this->none($this->why($type, $rule));
        }

        return ['value' => $value, 'note' => __(self::GENERATED)];
    }

    private function current(ActionType $type, Page $page): ?string
    {
        return match ($type) {
            ActionType::MetaTitleUpdate => $page->title, ActionType::MetaDescriptionUpdate => $page->meta_description, ActionType::HeadingUpdate => $page->h1[0] ?? null,
            ActionType::CanonicalUpdate => $page->canonical_url, default => null,
        };
    }

    /** @return Proposal */
    private function none(string $why): array
    {
        return ['value' => null, 'note' => $why];
    }

    private function why(ActionType $type, ?string $rule): string
    {
        return match (true) {
            in_array($rule, ['TITLE_DUPLICATE', 'TITLE_TOO_SHORT', 'META_DUPLICATE'], true) => __('A unique, accurate text cannot be invented from the existing page text. Write it by hand.'),
            $type === ActionType::ImageAltUpdate => __('Alt text must describe each image, which cannot be read from the page text. Write it by hand.'),
            $type === ActionType::InternalLinkAdd => __('Choosing where a link fits needs a person. Write the link by hand or accept a link idea in the AI Assistant.'),
            $type === ActionType::RedirectCreate => __('The right redirect target needs a person. Enter the address the old page should lead to.'),
            $type === ActionType::CanonicalUpdate => __('The correct canonical address depends on which page should rank. Enter it by hand.'),
            $type === ActionType::ManualTask => __('This is advice for a person to carry out: no change can be prepared automatically.'),
            default => __('The page does not contain enough text to prepare a safe value. Write it by hand.'),
        };
    }

    private function clean(?string $v): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $v)));
    }

    /** Cuts at a word boundary, never mid-word, and never adds characters. */
    private function cut(string $text, int $max): ?string
    {
        if ($text === '') {
            return null;
        }
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $head = mb_substr($text, 0, $max + 1);
        $pos = mb_strrpos($head, ' ');

        return $pos !== false && $pos > $max * 0.6 ? rtrim(mb_substr($head, 0, $pos), ' ,;:-–—|') : null;
    }

    /** Keeps the leading part of "Topic | Brand"-style titles that fits; falls back to a word-boundary cut. */
    private function shortenTitle(string $title, int $max): ?string
    {
        if (mb_strlen($title) <= $max) {
            return null;
        }
        $best = null;
        foreach (self::SEPARATORS as $sep) {
            $parts = explode($sep, $title);
            for ($n = count($parts) - 1; $n >= 1; $n--) {
                $cand = trim(implode($sep, array_slice($parts, 0, $n)));
                if ($cand !== '' && mb_strlen($cand) <= $max && ($best === null || mb_strlen($cand) > mb_strlen($best))) {
                    $best = $cand;
                    break;
                }
            }
        }

        return $best !== null && mb_strlen($best) >= 20 ? $best : $this->cut($title, $max);
    }

    private function fitWithBrand(string $h1, string $brand, int $max): ?string
    {
        $brand = $this->clean($brand);
        $withBrand = $brand !== '' ? $h1.' | '.$brand : $h1;

        return mb_strlen($withBrand) <= $max ? $withBrand : $this->cut($h1, $max);
    }

    private function stripBrand(string $title): string
    {
        foreach (self::SEPARATORS as $sep) {
            if (str_contains($title, $sep)) {
                $first = trim(explode($sep, $title)[0]);
                if (mb_strlen($first) >= 10) {
                    return $first;
                }
            }
        }

        return $title;
    }

    private function describe(Page $page): ?string
    {
        $text = $this->clean($page->intro_text ?: $page->text_excerpt);
        $cut = $this->cut($text, 155);

        return $cut !== null && mb_strlen($cut) >= 70 ? $cut : null;
    }

    private function selfCanonical(Page $page): ?string
    {
        $url = (string) ($page->final_url ?: $page->url);
        $ok = $page->status_code === 200 && $page->is_indexable && preg_match('~^https?://\S+$~', $url) && ! str_contains($url, '?');

        return $ok ? $url : null;
    }
}
