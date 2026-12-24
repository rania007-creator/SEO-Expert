<?php

declare(strict_types=1);

namespace App\Jobs\Monitoring;

use App\Models\VerificationCheck;
use App\Services\Monitoring\VerificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Module 11 (M11.2): one planned re-check of an executed change. Runs only while the check is still pending, so a second dispatch does nothing. */
class VerifyActionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public int $checkId)
    {
        $this->onQueue('default');
    }

    public function handle(VerificationService $verification): void
    {
        $check = VerificationCheck::query()->find($this->checkId);
        if ($check !== null && $check->status === 'pending') {
            $verification->run($check);
        }
    }
}
