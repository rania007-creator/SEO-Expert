<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** A crawl cannot be started (unverified project, unsafe address...). The message is safe to show to the user. */
class CrawlNotAllowedException extends RuntimeException {}
