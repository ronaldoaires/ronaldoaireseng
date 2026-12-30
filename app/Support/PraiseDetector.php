<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Tells comments that only need a thank-you ("Top demais 👏") from the ones
 * that deserve a real answer. Deliberately cautious: when in doubt, it is
 * not praise, so a question never ends up among the bulk thank-yous.
 */
class PraiseDetector
{
    private const MAX_WORDS = 10;

    private const PRAISE_WORDS = [
        'top', 'show', 'parabens', 'obrigado', 'obrigada', 'obg', 'valeu', 'vlw', 'otimo', 'otima', 'excelente',
        'perfeito', 'perfeita', 'sensacional', 'maravilha', 'maravilhoso', 'massa', 'brabo', 'braba', 'bom', 'boa',
        'muito bom', 'gostei', 'amei', 'adorei', 'incrivel', 'fantastico', 'espetacular', 'sucesso', 'concordo',
        'verdade', 'gratidao', 'agradeco', 'abraco', 'deus abencoe', 'aprendi', 'curti', 'legal', 'bacana', 'nota 10',
    ];

    /** Any of these hints at a question, a request, a doubt or a complaint. */
    private const BLOCKING_WORDS = [
        'nao', 'n', 'nunca', 'nem', 'sem', 'mas', 'porem', 'so que', 'como', 'qual', 'quais', 'quanto', 'quantos', 'quanta',
        'quando', 'onde', 'quem', 'porque', 'por que', 'pq', 'oq', 'o que', 'sera', 'duvida', 'pode', 'posso', 'podia',
        'poderia', 'consegue', 'tem', 'teria', 'quero', 'queria', 'preciso', 'gostaria', 'manda', 'envia', 'passa',
        'link', 'preco', 'valor', 'ajuda', 'explica', 'faz', 'fazer', 'errado', 'errada', 'erro', 'ruim', 'pessimo',
        'mentira', 'discordo', 'problema', 'se',
    ];

    private const NEGATIVE_EMOJIS = ['👎', '🤡', '💩', '🤮', '🤢', '😡', '😠', '🤬', '🙄', '😒', '🖕', '😂', '🤣', '🤔', '❓', '❔', '⁉', '😢', '😭'];

    public static function matches(?string $text): bool
    {
        $text = trim((string) $text);

        if ($text === '' || Str::contains($text, ['?', 'http', 'www.', ...self::NEGATIVE_EMOJIS])) {
            return false;
        }

        // Tagged people are not part of what is being said.
        $withoutMentions = trim(preg_replace('/@[\w.\-]+/u', ' ', $text));

        $words = Str::of($withoutMentions)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->squish()
            ->toString();

        if ($words === '') {
            // Only emojis (or only a tagged friend, which asks for no thank-you).
            return preg_match('/[\p{So}\p{Sk}]/u', $withoutMentions) === 1;
        }

        if (str_word_count($words, 0, '0123456789') > self::MAX_WORDS || self::hasAny($words, self::BLOCKING_WORDS)) {
            return false;
        }

        return self::hasAny($words, self::PRAISE_WORDS);
    }

    /**
     * @param  array<int, string>  $terms
     */
    private static function hasAny(string $words, array $terms): bool
    {
        return Str::contains(" {$words} ", array_map(fn (string $term) => " {$term} ", $terms));
    }
}
