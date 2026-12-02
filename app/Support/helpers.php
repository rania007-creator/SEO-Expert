<?php

if (! function_exists('array_diff_assoc_safe')) {
    /** Like array_diff_assoc but safe for non-string values. @return array<string, mixed> */
    function array_diff_assoc_safe(array $a, array $b): array
    {
        return array_filter($a, fn ($v, $k) => ! array_key_exists($k, $b) || $b[$k] !== $v, ARRAY_FILTER_USE_BOTH);
    }
}
