<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;

class RedirectChainRule extends AbstractRule
{
    public function code(): string
    {
        return 'REDIRECT_CHAIN';
    }

    public function title(): string
    {
        return 'Redirect chain';
    }

    public function explanation(): string
    {
        return 'The address redirects to another address that redirects again, so reaching the final page takes several hops.';
    }

    public function whyItMatters(): string
    {
        return 'Every extra hop slows the page down and loses a little ranking strength. Long chains may be abandoned by search engines.';
    }

    public function howToFix(): array
    {
        return [
            'Find the final address at the end of the chain (shown in the evidence).',
            'Change the first redirect so it points straight to the final address.',
            'Update internal links to use the final address directly.',
        ];
    }

    public function actionHint(): string
    {
        return 'redirect_create';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $min = max(2, (int) $ctx->threshold('redirect_chain_min_hops'));

        $query = $ctx->crawledPages()->whereNotNull('redirect_path')
            ->where(fn ($q) => $q->whereRaw('JSON_LENGTH(redirect_path) >= ?', [$min])->orWhere('fetch_error', 'too_many_redirects'))
            ->where(fn ($q) => $q->whereNull('fetch_error')->orWhere('fetch_error', '!=', 'redirect_loop'));

        foreach ($query->orderBy('id')->cursor() as $page) {
            $path = (array) $page->redirect_path;
            yield $this->forPage($page, [
                'current' => count($path).' redirects',
                'expected' => '1 redirect at most',
                'details' => $page->fetch_error === 'too_many_redirects' ? 'The chain is so long that the crawler gave up.' : 'The chain ends at '.$page->final_url,
                'path' => array_map(fn ($hop) => ['url' => $this->clip($hop['url'], 500), 'status' => $hop['status']], array_slice($path, 0, 20)),
                'final_url' => $this->clip($page->final_url, 500),
                'hops' => count($path),
            ]);
        }
    }
}
