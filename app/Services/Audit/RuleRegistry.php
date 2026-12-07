<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Enums\IssueGroup;
use InvalidArgumentException;

/** The rules the engine runs, built from config('seo.rules.registry'). The score calculator reads its groups from here too. */
class RuleRegistry
{
    /** @var array<string, Rule> */
    private array $rules = [];

    /** @param  list<class-string<Rule>>|null  $classes */
    public function __construct(?array $classes = null)
    {
        foreach ($classes ?? (array) config('seo.rules.registry') as $class) {
            $rule = app($class);
            if (! $rule instanceof Rule) {
                throw new InvalidArgumentException("$class does not implement ".Rule::class);
            }
            $this->rules[$rule->code()] = $rule;
        }
    }

    /** @return array<string, Rule> */
    public function all(): array
    {
        return $this->rules;
    }

    public function has(string $code): bool
    {
        return isset($this->rules[$code]);
    }

    public function get(string $code): Rule
    {
        return $this->rules[$code] ?? throw new InvalidArgumentException("Unknown rule [$code].");
    }

    /** Groups that have at least one rule: only these get a score ("not available" for the others). @return list<IssueGroup> */
    public function groups(): array
    {
        $groups = [];
        foreach ($this->rules as $rule) {
            $groups[$rule->group()->value] = $rule->group();
        }

        return array_values($groups);
    }

    /** @return array<string, Rule> */
    public function forGroup(IssueGroup $group): array
    {
        return array_filter($this->rules, fn (Rule $r) => $r->group() === $group);
    }
}
