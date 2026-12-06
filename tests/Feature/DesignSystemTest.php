<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Keeps the UI on one visual identity: colours come from the tokens in resources/css/app.css only. */
class DesignSystemTest extends TestCase
{
    use RefreshDatabase;

    private const LIGHT = ['--color-sidebar' => '#14264F', '--color-action' => '#2F6FED', '--color-bg' => '#F3F6FB',
        '--color-surface' => '#FFFFFF', '--color-border' => '#DDE3EE', '--color-text' => '#1F2A44', '--color-muted' => '#6B7894'];

    private const DARK = ['--color-sidebar' => '#09152D', '--color-bg' => '#071226', '--color-surface' => '#0D1B33',
        '--color-border' => '#1C3152', '--color-text' => '#F3F6FB', '--color-muted' => '#A8B6D0'];

    private const STATUS = ['--color-success' => '#1F9D62', '--color-warning' => '#E29A12', '--color-danger' => '#D64545',
        '--color-info' => '#2F6FED', '--color-neutral' => '#6B7894'];

    /** @return array<string, string> variable => value declared in the given CSS block */
    private function block(string $css, string $selector): array
    {
        preg_match('/(?:^|\n)'.preg_quote($selector, '/').'\s*\{(.*?)\n\}/s', $css, $m);
        preg_match_all('/(--[a-z-]+):\s*([^;]+);/', $m[1] ?? '', $vars, PREG_SET_ORDER);

        return collect($vars)->mapWithKeys(fn ($v) => [$v[1] => trim($v[2])])->all();
    }

    public function test_theme_tokens_use_the_exact_specified_hex_values(): void
    {
        $css = File::get(resource_path('css/app.css'));
        $light = $this->block($css, ':root');
        $dark = $this->block($css, '.dark');

        foreach (self::LIGHT + self::STATUS as $name => $hex) {
            $this->assertSame($hex, $light[$name] ?? null, "light {$name}");
        }
        foreach (self::DARK as $name => $hex) {
            $this->assertSame($hex, $dark[$name] ?? null, "dark {$name}");
        }
        $this->assertArrayNotHasKey('--color-success', $dark, 'status colours are shared by both themes');
        $this->assertSame('#2F6FED', $light['--color-action'], 'the action colour is the same in both themes');
        $this->assertArrayNotHasKey('--color-action', $dark);
    }

    public function test_views_use_semantic_tokens_not_raw_palette_or_hex_colours(): void
    {
        $offenders = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            if (str_contains($file->getPathname(), 'mail')) {
                continue; // mail templates use the framework's own mail theme
            }
            if (str_ends_with($file->getFilename(), 'pdf.blade.php')) {
                continue; // PDF documents are rendered standalone (no CSS variables, no theme), so they need literal colours
            }
            $source = File::get($file->getPathname());
            if (preg_match_all('/\b(?:bg|text|border|ring|fill|stroke|from|to|via|divide|placeholder)-(?:gray|slate|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose|black)(?:-\d{2,3})?\b|#[0-9a-fA-F]{6}\b|\bdark:/', $source, $m)) {
                $offenders[$file->getRelativePathname()] = array_unique($m[0]);
            }
        }

        $this->assertSame([], $offenders, 'use bg-surface/text-ink/border-line/... (see tailwind.config.js)');
    }

    public function test_every_page_ships_the_theme_toggle_and_early_theme_script(): void
    {
        $this->get('/login')->assertOk()->assertSee("localStorage.getItem('theme')", false)->assertSee('Switch to dark theme');
        $this->get('/')->assertOk()->assertSee('Switch to dark theme');
        $this->get('/no-such-page')->assertNotFound()->assertSee('Switch to dark theme');
    }

    public function test_login_page_follows_the_design_reference(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('Welcome back')->assertSee('Sign in to your SEO EXPERT account')
            ->assertSee('Crawl and audit websites')->assertSee('Get AI recommendations')->assertSee('Approve and track SEO actions')
            ->assertSee('Protected by role-based access control')->assertSee('Forgot your password?');
    }
}
