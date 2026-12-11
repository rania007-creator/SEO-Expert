<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Js;

/** Builds the small Alpine expressions the administration views attach to buttons (JSON-encoded, safe inside an HTML attribute). */
final class AdminUi
{
    /** Opens the shared confirmation dialog; the action is a POST (or $method) to $action. */
    public static function confirm(string $title, string $message, string $label, string $action, bool $danger = false, string $method = 'POST'): string
    {
        return '$store.adminUi.confirm('.Js::from(compact('title', 'message', 'label', 'action', 'danger', 'method')).')';
    }

    /** Loads $url into the dialog body $name and opens it. */
    public static function remote(string $name, string $url): string
    {
        return "\$dispatch('remote-load', ".Js::from(['name' => $name, 'url' => $url]).')';
    }
}
