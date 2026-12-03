<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class CrawlAlreadyRunningException extends RuntimeException
{
    public function __construct(string $message = 'A crawl is already running for this project. Wait for it to finish or cancel it first.')
    {
        parent::__construct($message);
    }
}
