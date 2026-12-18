<?php

declare(strict_types=1);

namespace Tests\Feature\Actions;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Guide M9.2 and R11a: only ActionWorkflow writes `actions.status`; the AI layer has no path to execution. */
class ActionArchitectureTest extends TestCase
{
    public function test_only_the_workflow_writes_the_action_status(): void
    {
        $bad = [];
        foreach ((new Finder)->files()->in(app_path())->name('*.php') as $f) {
            if ($f->getFilename() === 'ActionWorkflow.php') {
                continue;
            }
            $src = $f->getContents();
            if (preg_match('/->status\s*=[^=>]/', $src) && str_contains($src, 'App\\Models\\Action;')) {
                $bad[] = $f->getRelativePathname().' assigns ->status';
            }
            if (preg_match("/Action::[^;]*->update\\(\\s*\\[\\s*'status'/s", $src) || preg_match("/forceFill\\(\\s*\\[\\s*'status'/", $src) && str_contains($src, 'App\\Models\\Action;')) {
                $bad[] = $f->getRelativePathname().' writes status directly';
            }
        }
        $this->assertSame([], $bad);
    }

    public function test_the_ai_layer_never_references_execution(): void
    {
        $bad = [];
        foreach ((new Finder)->files()->in(app_path('Services/Ai'))->name('*.php') as $f) {
            if (preg_match('/App\\\\(Services\\\\Execution|Services\\\\Actions|Jobs\\\\Actions|Contracts\\\\ExecutionContract)/', $f->getContents())) {
                $bad[] = $f->getFilename();
            }
        }
        $this->assertSame([], $bad);
    }
}
