<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class RedirectLoopRule extends AbstractRule
{
    public function code(): string
    {
        return 'REDIRECT_LOOP';
    }

    public function title(): string
    {
        return 'Redirect loop';
    }

    public function explanation(): string
    {
        return 'The address redirects to another address which redirects back, so the page can never load.';
    }

    public function whyItMatters(): string
    {
        return 'Browsers show an error ("too many redirects") and search engines cannot reach the content at all.';
    }

    public function howToFix(): array
    {
        return [
            'Look at the redirect rules (server config, .htaccess, CMS or plugin settings) for the addresses in the evidence.',
            'Remove the rule that sends the visitor back, so the chain ends on a real page.',
            'Test the address in a private browser window and run a new crawl.',
        ];
    }

    public function actionHint(): string
    {
        return 'redirect_create';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        foreach ($ctx->crawledPages()->where('fetch_error', 'redirect_loop')->orderBy('id')->cursor() as $page) {
            $path = (array) $page->redirect_path;
            yield $this->forPage($page, [
                'current' => 'redirect loop', 'expected' => 'a page that loads',
                'details' => 'The redirects lead back to an address that was already visited.',
                'path' => array_map(fn ($hop) => ['url' => $this->clip($hop['url'], 500), 'status' => $hop['status']], array_slice($path, 0, 20)),
            ]);
        }
    }
}
