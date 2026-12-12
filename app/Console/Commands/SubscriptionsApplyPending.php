<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Admin\SubscriptionService;
use Illuminate\Console\Command;

class SubscriptionsApplyPending extends Command
{
    protected $signature = 'subscriptions:apply-pending';

    protected $description = 'Apply scheduled subscription plan changes that are due';

    public function handle(SubscriptionService $subscriptions): int
    {
        $this->info('Applied '.$subscriptions->applyPending().' scheduled plan change(s).');

        return self::SUCCESS;
    }
}
