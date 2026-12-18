<?php

declare(strict_types=1);

namespace App\Enums;

enum PlatformAlertType: string
{
    case JobFailed = 'job_failed';
    case IntegrationError = 'integration_error';
    case SecurityEvent = 'security_event';
}
