<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Finds the known name that a new one was probably meant to be. It is only a
 * hint for people, who know better.
 *
 * In names of people, titles and a wrong letter don't matter. In codes every
 * letter does: "TPL A" isn't "TPL B".
 */
final class SimilarNames
{
    /** In front of a name. Behind it, everything after a comma is a title. */
    private const array TITLES = ['apt', 'dr', 'dra', 'drg', 'drh', 'drs', 'h', 'hj', 'ir', 'prof'];

    /** @var array<array-key, string> By what is left without spaces and signs */
    private array $names = [];

    /**
     * @param  iterable<string>  $names
     */
    public function __construct(iterable $names = [], private readonly bool $people = false)
    {
        foreach ($names as $name) {
            $this->add($name);
        }
    }

    public function add(string $name): void
    {
        $this->names[$this->plain($name)] ??= $name;
    }

    public function find(string $name): ?string
    {
        $plain = $this->plain($name);

        return $this->names[$plain] ?? ($this->people ? $this->almost($plain) : null);
    }

    private function almost(string $plain): ?string
    {
        $length = strlen($plain);
        $mistakes = match (true) {
            $length >= 10 => 2,
            $length >= 6 => 1,
            default => 0,
        };

        foreach ($this->names as $other => $name) {
            $other = (string) $other;

            if (abs(strlen($other) - $length) <= $mistakes
                && self::digits($other) === self::digits($plain)
                && levenshtein($other, $plain) <= $mistakes) {
                return $name;
            }
        }

        return null;
    }

    private function plain(string $name): string
    {
        $words = preg_split(
            '/[^\p{L}\p{N}]+/u',
            Str::lower($this->people ? Str::before($name, ',') : $name),
            flags: PREG_SPLIT_NO_EMPTY,
        ) ?: [];

        return implode('', $this->people ? array_diff($words, self::TITLES) : $words);
    }

    private static function digits(string $text): string
    {
        return (string) preg_replace('/\D+/', ' ', $text);
    }
}
