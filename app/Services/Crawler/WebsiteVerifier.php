<?php

declare(strict_types=1);

namespace App\Services\Crawler;

use App\Contracts\HttpFetcher;
use App\Enums\ProjectStatus;
use App\Enums\VerificationMethod;
use App\Models\Project;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Symfony\Component\DomCrawler\Crawler;
use Throwable;

/**
 * Proves site ownership (guide M2.11): the owner either adds <meta name="seo-expert-verification" content="TOKEN">
 * to the home page or publishes /seo-expert-verification-TOKEN.txt containing the token. A domain can be verified
 * by only one project at a time (unique index on projects.verified_domain).
 */
class WebsiteVerifier
{
    public const META_NAME = 'seo-expert-verification';

    public function __construct(private HttpFetcher $fetcher, private SsrfGuard $guard, private AuditLogger $audit) {}

    public static function fileName(Project $project): string
    {
        return 'seo-expert-verification-'.$project->verification_token.'.txt';
    }

    public static function metaTag(Project $project): string
    {
        return '<meta name="'.self::META_NAME.'" content="'.$project->verification_token.'">';
    }

    public function verify(Project $project, VerificationMethod $method, ?User $actor = null): VerificationResult
    {
        $check = $this->check($project, $method);

        if (! $check->success) {
            $this->audit->logSafely('website.verification_failed', $project, [], ['method' => $method->value, 'reason' => $check->message], subject: $project, actor: $actor);

            return $check;
        }

        $taken = Project::query()->where('verified_domain', $project->domain)->whereKeyNot($project->id)->exists();
        if ($taken) {
            return $this->rejectTaken($project, $method, $actor);
        }

        $project->forceFill([
            'verified_at' => now(), 'verification_method' => $method, 'status' => ProjectStatus::Active, 'verification_checked_at' => now(),
        ]);
        try {
            $project->save();
        } catch (UniqueConstraintViolationException) {
            // Lost a race with another project verifying the same domain.
            $project->refresh();

            return $this->rejectTaken($project, $method, $actor);
        }

        $this->audit->log('website.verified', $project, [], ['method' => $method->value, 'domain' => $project->domain], subject: $project, actor: $actor);

        return $check;
    }

    /**
     * Monthly re-check of a verified project. Only a definite "the proof is gone" removes verification; a site
     * that is merely down or slow is left as it is.
     */
    public function recheck(Project $project): VerificationResult
    {
        $method = $project->verification_method ?? VerificationMethod::MetaTag;
        $check = $this->check($project, $method);

        if ($check->success) {
            $project->forceFill(['verification_checked_at' => now()])->save();

            return $check;
        }
        if ($check->inconclusive) {
            return $check;
        }

        $project->forceFill(['status' => ProjectStatus::Unverified, 'verification_checked_at' => now()])->save();
        $this->audit->log('website.unverified', $project, ['status' => 'active'], ['status' => 'unverified', 'reason' => $check->message], subject: $project);

        return $check;
    }

    /** Fetches the proof and judges it. Does not change the project. */
    public function check(Project $project, VerificationMethod $method): VerificationResult
    {
        try {
            $this->guard->assertSafe($project->base_url);
        } catch (UnsafeUrlException $e) {
            return new VerificationResult(false, $e->getMessage());
        }

        $base = rtrim($project->base_url, '/');
        $options = new FetchOptions(
            maxBodyKb: $method === VerificationMethod::File ? 4 : null,
            // Verification must happen on the project's own site: a redirect to another domain proves nothing.
            allowHop: fn (string $next) => UrlNormalizer::isInternal($next, $project->domain),
        );

        $url = $method === VerificationMethod::File ? $base.'/'.self::fileName($project) : $base.'/';
        $result = $this->fetcher->fetch($url, $options);

        if ($result->error === FetchResult::ERR_BLOCKED) {
            return new VerificationResult(false, $result->errorMessage ?? 'The address cannot be requested.');
        }
        if ($result->error === FetchResult::ERR_REDIRECT_BLOCKED) {
            return new VerificationResult(false, 'The website redirects to a different domain, so it could not be verified. Add the proof to the website that answers on '.$project->domain.'.', inconclusive: false);
        }
        if ($result->failed() || $result->status === null) {
            return new VerificationResult(false, 'The website could not be reached ('.str_replace('_', ' ', (string) $result->error).'). Check that it is online and try again.', inconclusive: true);
        }
        if ($result->status >= 500) {
            return new VerificationResult(false, "The website answered with an error (HTTP {$result->status}). Try again in a few minutes.", inconclusive: true);
        }

        if ($method === VerificationMethod::File) {
            if ($result->status !== 200) {
                return new VerificationResult(false, "The verification file was not found (HTTP {$result->status}). Upload ".self::fileName($project).' to the root of the site.');
            }

            return hash_equals($project->verification_token, trim($result->body))
                ? new VerificationResult(true, 'The verification file was found.')
                : new VerificationResult(false, 'The verification file exists but its content does not match the token.');
        }

        if ($result->status !== 200) {
            return new VerificationResult(false, "The home page answered with HTTP {$result->status}, so the meta tag could not be checked.");
        }

        return $this->pageHasToken($result->body, $project->verification_token)
            ? new VerificationResult(true, 'The verification meta tag was found.')
            : new VerificationResult(false, 'The verification meta tag was not found in the <head> of the home page.');
    }

    private function pageHasToken(string $html, string $token): bool
    {
        try {
            $crawler = new Crawler;
            $crawler->addHtmlContent($html, 'UTF-8');
            $found = false;
            $crawler->filterXPath('//head//meta | //meta')->each(function (Crawler $node) use ($token, &$found) {
                if (strtolower((string) $node->attr('name')) === self::META_NAME && hash_equals($token, trim((string) $node->attr('content')))) {
                    $found = true;
                }
            });

            return $found;
        } catch (Throwable) {
            return false;
        }
    }

    private function rejectTaken(Project $project, VerificationMethod $method, ?User $actor): VerificationResult
    {
        $result = new VerificationResult(false, 'This domain is already verified by another project. A domain can belong to only one project at a time.');
        $this->audit->logSafely('website.verification_failed', $project, [], ['method' => $method->value, 'reason' => $result->message], subject: $project, actor: $actor);

        return $result;
    }
}
