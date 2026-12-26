<?php

declare(strict_types=1);

namespace App\Services\Reports;

use RuntimeException;
use Throwable;

/** A section of a report could not be built. The message names the section (shown to the user); the cause stays in the log only. */
class ReportBuildException extends RuntimeException
{
    public function __construct(public readonly string $section, Throwable $previous)
    {
        parent::__construct('The section "'.$section.'" could not be built.', 0, $previous);
    }
}
