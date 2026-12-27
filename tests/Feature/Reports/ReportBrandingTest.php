<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\Role;
use App\Services\Reports\ReportBranding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesProjects;
use Tests\TestCase;

/** Module 12 branding (M12.7): stored in projects.settings.report_branding, logo upload security, private storage served through a controller. */
class ReportBrandingTest extends TestCase
{
    use CreatesProjects, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function png(int $w = 40, int $h = 20): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, (int) imagecolorallocate($im, 47, 111, 237));
        ob_start();
        imagepng($im);
        imagedestroy($im);

        return (string) ob_get_clean();
    }

    private function upload($project, UploadedFile $file)
    {
        return $this->actingAs($project->owner)->post(route('reports.branding.logo.store', $project), ['logo' => $file], ['Accept' => 'application/json']);
    }

    public function test_branding_is_saved_in_project_settings_and_other_settings_are_kept(): void
    {
        $project = $this->createProject();
        $project->forceFill(['settings' => array_merge((array) $project->settings, ['crawl' => ['max_pages' => 50]])])->save();
        $verified = $project->settings['verified_domain'] ?? null;

        $this->actingAs($project->owner)->postJson(route('reports.branding.update', $project), ['title' => 'Client report', 'subtitle' => 'Q4', 'accent' => 'success', 'prepared_by' => 'Agency', 'client' => 'ACME'])
            ->assertOk()->assertJsonPath('branding.accent', 'success');

        $settings = $project->refresh()->settings;
        $this->assertSame(['max_pages' => 50], $settings['crawl']);
        $this->assertSame($verified, $settings['verified_domain'] ?? null);
        $this->assertSame('Client report', $settings[ReportBranding::KEY]['title']);
        $this->assertSame('ACME', $settings[ReportBranding::KEY]['client']);
        $this->actingAs($project->owner)->postJson(route('reports.branding.update', $project), ['title' => 'x', 'accent' => '#ff0000'])->assertJsonValidationErrors('accent');
        $this->assertTrue(app(ReportBranding::class)->get($project)['show_credit'], 'The SEO EXPERT credit stays on (Extension E3 is not implemented).');
    }

    public function test_a_valid_logo_is_re_encoded_stored_privately_and_served_through_the_controller(): void
    {
        $project = $this->createProject();
        $this->upload($project, UploadedFile::fake()->createWithContent('logo.jpg', $this->png()))->assertOk();

        $path = app(ReportBranding::class)->get($project->refresh())['logo_path'];
        $this->assertMatchesRegularExpression('#^report-logos/'.$project->id.'/[A-Za-z0-9]{40}\.png$#', $path);
        Storage::disk('local')->assertExists($path);
        $viewer = $this->userWithRole($project, Role::Viewer);
        $res = $this->actingAs($viewer)->get(route('reports.branding.logo', $project))->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith("\x89PNG", $res->streamedContent());
        $this->actingAs($viewer)->post(route('reports.branding.logo.store', $project), ['logo' => UploadedFile::fake()->createWithContent('l.png', $this->png())], ['Accept' => 'application/json'])->assertForbidden();

        $this->upload($project, UploadedFile::fake()->createWithContent('logo2.png', $this->png(10, 10)))->assertOk();
        Storage::disk('local')->assertMissing($path); // the replaced logo is deleted
        $this->actingAs($project->owner)->deleteJson(route('reports.branding.logo.destroy', $project))->assertOk();
        $this->assertSame([], Storage::disk('local')->allFiles('report-logos'));
        $this->actingAs($project->owner)->get(route('reports.branding.logo', $project))->assertNotFound();
    }

    public function test_dangerous_uploads_are_rejected(): void
    {
        $project = $this->createProject();

        $this->upload($project, UploadedFile::fake()->createWithContent('shell.png', '<?php system($_GET["c"]); ?>'))->assertJsonValidationErrors('logo');
        $this->upload($project, UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'))->assertJsonValidationErrors('logo');
        $this->upload($project, UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'))->assertJsonValidationErrors('logo');
        $this->upload($project, UploadedFile::fake()->createWithContent('logo.php', $this->png()))->assertJsonValidationErrors('logo');
        $this->upload($project, UploadedFile::fake()->create('big.png', 2049, 'image/png'))->assertJsonValidationErrors('logo');

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertNull(app(ReportBranding::class)->get($project->refresh())['logo_path']);
    }

    public function test_a_polyglot_image_is_stripped_by_re_encoding(): void
    {
        $project = $this->createProject();
        $this->upload($project, UploadedFile::fake()->createWithContent('poly.png', $this->png().'<?php system("id"); ?>'))->assertOk();

        $stored = (string) Storage::disk('local')->get(app(ReportBranding::class)->get($project->refresh())['logo_path']);
        $this->assertStringNotContainsString('<?php', $stored);
        $this->assertStringStartsWith("\x89PNG", $stored);
    }

    public function test_branding_text_is_escaped_on_the_reports_page(): void
    {
        $project = $this->createProject();
        $this->actingAs($project->owner)->postJson(route('reports.branding.update', $project), ['title' => '<script>alert(1)</script>', 'accent' => 'action'])->assertOk();

        $this->actingAs($project->owner)->get(route('reports.index', $project))->assertOk()->assertDontSee('<script>alert(1)</script>', false);
    }
}
