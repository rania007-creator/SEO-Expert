<?php

declare(strict_types=1);

namespace App\Services\Reports\Sections;

use App\Services\Reports\ReportContext;

/** One section of a report (guide M12.4). build() returns plain data; the PDF template renders it. */
interface Section
{
    public function key(): string;

    public function label(): string;

    /** @return array<string, mixed> */
    public function build(ReportContext $ctx): array;
}
