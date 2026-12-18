<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\InternalLinkAccepted;
use App\Services\Actions\ActionFactory;
use Throwable;

class CreateActionFromLinkSuggestion
{
    public function __construct(private ActionFactory $factory) {}

    public function handle(InternalLinkAccepted $event): void
    {
        try {
            $this->factory->fromLinkSuggestion($event->link, $event->by);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
