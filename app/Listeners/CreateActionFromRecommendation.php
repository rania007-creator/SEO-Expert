<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\RecommendationCreated;
use App\Services\Actions\ActionFactory;
use Throwable;

class CreateActionFromRecommendation
{
    public function __construct(private ActionFactory $factory) {}

    public function handle(RecommendationCreated $event): void
    {
        try {
            $this->factory->fromRecommendation($event->recommendation);
        } catch (Throwable $e) {
            report($e);   // a problem in the Action Center must never break the recommendation run
        }
    }
}
