<?php

declare(strict_types=1);

namespace App\Services\Crawler;

use RuntimeException;

/** Thrown by SsrfGuard when a URL must not be requested (private address, bad scheme/port, credentials...). */
class UnsafeUrlException extends RuntimeException {}
