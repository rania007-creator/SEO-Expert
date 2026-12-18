<?php

declare(strict_types=1);

namespace App\Services\Actions;

use App\Enums\ActionType;

/** Checks a proposed value for its action type (guide M9.4: "proposed value not empty/valid for the type"). Returns an error message or null. */
class ValueRules
{
    public const MAX = 2000;

    public static function check(ActionType $type, ?string $value): ?string
    {
        $v = trim((string) $value);
        if ($type === ActionType::ManualTask || $type === ActionType::PageDelete) {
            return mb_strlen($v) > self::MAX ? __('Keep it under :n characters.', ['n' => number_format(self::MAX)]) : null;
        }
        if ($v === '') {
            return __('The proposed value is empty. Edit it before approving.');
        }
        if (mb_strlen($v) > self::MAX) {
            return __('Keep it under :n characters.', ['n' => number_format(self::MAX)]);
        }
        $limit = match ($type) {
            ActionType::MetaTitleUpdate => 200, ActionType::MetaDescriptionUpdate => 500, ActionType::HeadingUpdate => 200, ActionType::ImageAltUpdate => 300,
            ActionType::CanonicalUpdate, ActionType::RedirectCreate, ActionType::UrlSlugChange => 500, default => self::MAX,
        };
        if (mb_strlen($v) > $limit) {
            return __('This value is too long for this type of change (at most :n characters).', ['n' => $limit]);
        }
        if (in_array($type, [ActionType::CanonicalUpdate, ActionType::RedirectCreate, ActionType::UrlSlugChange], true) && ! preg_match('~^(https?://\S+|/\S*)$~i', $v)) {
            return __('Enter a web address or a path that starts with /.');
        }
        if ($type === ActionType::InternalLinkAdd && ! preg_match('~href\s*=\s*["\']?(/|https?://)~i', $v)) {
            return __('Include the link, for example <a href="/page">anchor text</a>.');
        }

        return null;
    }
}
