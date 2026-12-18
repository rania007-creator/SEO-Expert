<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\InternalLinkSuggestion;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** An internal-link idea was accepted (Module 8). The Action Center listens and creates an `internal_link_add` action. */
class InternalLinkAccepted
{
    use Dispatchable;

    public function __construct(public InternalLinkSuggestion $link, public ?User $by = null) {}
}
