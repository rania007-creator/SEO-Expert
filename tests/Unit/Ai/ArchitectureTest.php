<?php

declare(strict_types=1);

namespace Tests\Unit\Ai;

use PHPUnit\Framework\TestCase;

/** M8.11 / R11(a): the AI layer only suggests. No class of it (or its controller or job) may reach the execution layer. */
class ArchitectureTest extends TestCase
{
    /** @return list<string> */
    private function files(): array
    {
        $root = dirname(__DIR__, 3).'/app';
        $dirs = [$root.'/Services/Ai', $root.'/Http/Controllers/Recommendations', $root.'/Jobs/Ai'];
        $out = [];
        foreach ($dirs as $d) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($d, \FilesystemIterator::SKIP_DOTS)) as $f) {
                if ($f->getExtension() === 'php') {
                    $out[] = $f->getPathname();
                }
            }
        }

        return $out;
    }

    public function test_ai_classes_never_reference_execution_approval_or_website_adapters(): void
    {
        $files = $this->files();
        $this->assertGreaterThan(15, count($files));
        foreach ($files as $file) {
            $code = (string) file_get_contents($file);
            foreach (['Services\\Execution', 'ActionWorkflow', 'WebsiteAdapter', 'Services\\Actions', 'App\\Models\\Action'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $code, basename($file).' must not reference '.$forbidden);
            }
        }
    }

    public function test_no_class_outside_the_provider_adapters_talks_http_to_a_model_directly(): void
    {
        foreach ($this->files() as $file) {
            if (in_array(basename($file), ['AbstractHttpLlmClient.php'], true)) {
                continue;
            }
            $this->assertStringNotContainsString('Http::', (string) file_get_contents($file), basename($file));
        }
    }

    public function test_provider_specific_names_stay_inside_the_adapters(): void
    {
        foreach ($this->files() as $file) {
            if (in_array(basename($file), ['AnthropicClient.php', 'OpenAiCompatibleClient.php', 'AiExplorer.php'], true)) {
                continue;
            }
            $this->assertDoesNotMatchRegularExpression('/api\.openai\.com|api\.anthropic\.com|x-api-key|chat\/completions/', (string) file_get_contents($file), basename($file));
        }
    }
}
