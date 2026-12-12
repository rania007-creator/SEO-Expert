<?php

declare(strict_types=1);

namespace App\Enums;

enum PlatformProblemType: string
{
    case FailedJob = 'failed_job';
    case ExpiredIntegration = 'expired_integration';
    case LockedAccount = 'locked_account';
    case RepeatedError = 'repeated_error';
}
