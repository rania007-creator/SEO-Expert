<?php

declare(strict_types=1);

namespace App\Enums;

enum ActionType: string
{
    case MetaTitleUpdate = 'meta_title_update';
    case MetaDescriptionUpdate = 'meta_description_update';
    case ImageAltUpdate = 'image_alt_update';
    case InternalLinkAdd = 'internal_link_add';
    case HeadingUpdate = 'heading_update';
    case CanonicalUpdate = 'canonical_update';
    case RedirectCreate = 'redirect_create';
    case UrlSlugChange = 'url_slug_change';
    case PageDelete = 'page_delete';
    case ContentUpdate = 'content_update';
    case ManualTask = 'manual_task';

    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
