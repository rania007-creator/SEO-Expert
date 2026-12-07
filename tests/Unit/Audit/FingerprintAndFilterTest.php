<?php

namespace Tests\Unit\Audit;

use App\Models\Issue;
use App\Services\Audit\IssueFilter;
use Illuminate\Http\Request;
use Tests\TestCase;

class FingerprintAndFilterTest extends TestCase
{
    public function test_fingerprint_is_stable_and_sensitive_to_every_part(): void
    {
        $base = Issue::fingerprint('HTTP_4XX', sha1('https://a.test/x'), '');

        $this->assertSame(sha1('HTTP_4XX|'.sha1('https://a.test/x').'|'), $base);
        $this->assertSame($base, Issue::fingerprint('HTTP_4XX', sha1('https://a.test/x'), ''));
        $this->assertNotSame($base, Issue::fingerprint('HTTP_5XX', sha1('https://a.test/x'), ''));
        $this->assertNotSame($base, Issue::fingerprint('HTTP_4XX', sha1('https://a.test/y'), ''));
        $this->assertNotSame($base, Issue::fingerprint('HTTP_4XX', sha1('https://a.test/x'), 'other'));
        $this->assertSame(40, strlen($base));
    }

    public function test_filters_drop_unknown_values(): void
    {
        $filters = IssueFilter::filters(Request::create('/x', 'GET', [
            'severity' => 'catastrophic', 'group' => 'nope', 'status' => "open'; DROP TABLE issues;--", 'rule' => 'http_4xx', 'change' => 'weird', 'q' => '  spaced  ',
        ]));

        $this->assertSame(['q' => 'spaced', 'severity' => '', 'group' => '', 'status' => '', 'rule' => 'HTTP_4XX', 'change' => ''], $filters);
    }

    public function test_a_rule_filter_must_look_like_a_rule_code(): void
    {
        $this->assertSame('', IssueFilter::filters(Request::create('/x', 'GET', ['rule' => "A' OR 1=1"]))['rule']);
    }
}
