<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Recommendation;
use Illuminate\Foundation\Events\Dispatchable;

/** A recommendation was written (Module 8). The Action Center listens and creates an action from it (guide M9.3). */
class RecommendationCreated
{
    use Dispatchable;

    public function __construct(public Recommendation $recommendation) {}
}
