<?php

declare(strict_types=1);

namespace App\Services\Competitors;

/** Stop-words per language for topic extraction (guide M7.4). Unknown languages fall back to English. */
final class StopWords
{
    private const EN = 'a about above after again all also am an and any are as at be because been before being below between both but by can could did do does doing down during each few for from further had has have having he her here hers him his how i if in into is it its just me more most my no nor not now of off on once only or other our out over own same she should so some such than that the their them then there these they this those through to too under until up us very was we were what when where which while who whom why will with would you your yours get gets best top new use used using need needs make makes way ways one two three guide tips read more click page home blog menu search login sign contact';

    private const ES = 'a al algo como con de del el ella ellas ellos en es esta este esto la las lo los mas me mi muy no nos o para pero por que se si sin su sus un una uno y ya';

    private const FR = 'a au aux avec ce ces dans de des du elle en et il ils je la le les leur lui ma mais me mes mon ne nos notre nous on ou par pas pour qu que qui sa se ses son sur ta te tes ton tu un une vos votre vous';

    private const DE = 'aber alle als am an auch auf aus bei bin bis das dass dem den der des die dies dir du ein eine einem einen einer er es fur hat ich ihr im in ist ja kann mit nach nicht noch nur oder sich sie sind so und uns von vor was wie wir wird zu zum zur';

    /** @var array<string, array<string, true>> */
    private static array $cache = [];

    /** @return array<string, true> */
    public static function forLanguage(?string $lang): array
    {
        $code = strtolower(substr((string) $lang, 0, 2));
        $code = in_array($code, ['es', 'fr', 'de'], true) ? $code : 'en';

        return self::$cache[$code] ??= array_fill_keys(explode(' ', match ($code) {
            'es' => self::ES, 'fr' => self::FR, 'de' => self::DE, default => self::EN,
        }), true);
    }
}
