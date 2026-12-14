<?php

declare(strict_types=1);

namespace Brkgltmrk\TurkishSearchIntent;

/**
 * Turns a short Turkish search ("netflix korku filmleri") into an Intent.
 *
 * Every word of the input must be explained by the dictionaries: as part of
 * a platform, genre, type or sort phrase, or as a filler word ("izle",
 * "öner"). If one word is unknown, or two different values compete for the
 * same field, parse() returns null instead of guessing.
 *
 * The algorithm is mirrored in js/src/core.js; both are tested against
 * fixtures/cases.json.
 */
final class IntentParser
{
    /** Inputs with more words than this are not search intents; parse() returns null. */
    public const MAX_WORDS = 32;

    /** Inputs longer than this many characters are rejected before folding. */
    public const MAX_LENGTH = 1000;

    public const SLOTS = ['platform', 'genre', 'type', 'sort'];

    private const FILES = [
        'platform' => 'platforms.json',
        'genre' => 'genres.json',
        'type' => 'types.json',
        'sort' => 'sort.json',
        'fillers' => 'fillers.json',
        'suffixes' => 'suffixes.json',
    ];

    private const FILLER = 'filler';

    private static ?self $default = null;

    /** @var array<string, array{0: string, 1: string}> folded phrase => [slot, id] */
    private array $phrases = [];

    /** @var array<string, list<string>> slot => folded suffixes, longest first */
    private array $suffixes = [];

    private int $longest = 1;

    /**
     * @param array{
     *     platform?: array<string, list<string>>,
     *     genre?: array<string, list<string>>,
     *     type?: array<string, list<string>>,
     *     sort?: array<string, list<string>>,
     *     fillers?: list<string>,
     *     suffixes?: array<string, list<string>>
     * } $dictionaries
     *
     * @throws \InvalidArgumentException on malformed dictionaries or when one phrase maps to two values
     */
    public function __construct(private readonly array $dictionaries)
    {
        foreach (array_keys($dictionaries) as $key) {
            if (!in_array($key, [...self::SLOTS, 'fillers', 'suffixes'], true)) {
                throw new \InvalidArgumentException(sprintf('Unknown dictionary "%s".', (string) $key));
            }
        }

        foreach (self::SLOTS as $slot) {
            $values = $dictionaries[$slot] ?? [];
            if (!is_array($values)) {
                throw new \InvalidArgumentException(sprintf('Dictionary "%s" must map ids to lists of terms.', $slot));
            }
            foreach ($values as $id => $terms) {
                if (!is_string($id) || $id === '' || !is_array($terms)) {
                    throw new \InvalidArgumentException(sprintf('Dictionary "%s" must map ids to lists of terms.', $slot));
                }
                foreach ($terms as $term) {
                    $this->addPhrase($term, $slot, $id);
                }
            }
        }

        foreach ($dictionaries['fillers'] ?? [] as $term) {
            $this->addPhrase($term, self::FILLER, '');
        }

        foreach (self::SLOTS as $slot) {
            $list = [];
            foreach ($dictionaries['suffixes'][$slot] ?? [] as $suffix) {
                $folded = is_string($suffix) ? TextFolder::fold($suffix) : '';
                if ($folded === '' || str_contains($folded, ' ')) {
                    throw new \InvalidArgumentException(sprintf('Invalid suffix for "%s".', $slot));
                }
                $list[$folded] = true;
            }
            $list = array_map('strval', array_keys($list));
            usort($list, static fn(string $a, string $b): int => strlen($b) <=> strlen($a) ?: strcmp($a, $b));
            $this->suffixes[$slot] = $list;
        }
    }

    /**
     * The parser with the dictionaries bundled in data/.
     */
    public static function create(): self
    {
        return self::$default ??= self::fromDirectory(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data');
    }

    /**
     * Reads platforms.json, genres.json, types.json, sort.json and, when
     * present, fillers.json and suffixes.json from $directory.
     *
     * @throws \InvalidArgumentException
     */
    public static function fromDirectory(string $directory): self
    {
        $dictionaries = [];
        foreach (self::FILES as $key => $file) {
            $path = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $file;
            if (!is_file($path)) {
                if ($key === 'fillers' || $key === 'suffixes') {
                    continue;
                }
                throw new \InvalidArgumentException(sprintf('Dictionary file "%s" is missing.', $path));
            }
            try {
                $dictionaries[$key] = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                throw new \InvalidArgumentException(sprintf('Dictionary file "%s" is not valid JSON.', $path), 0, $e);
            }
        }

        return new self($dictionaries);
    }

    /**
     * A copy with extra terms for one value, e.g. withTerms('platform', 'netflix', ['nflx']).
     *
     * @param list<string> $terms
     */
    public function withTerms(string $slot, string $id, array $terms): self
    {
        if (!in_array($slot, self::SLOTS, true)) {
            throw new \InvalidArgumentException(sprintf('Unknown slot "%s".', $slot));
        }

        $dictionaries = $this->dictionaries;
        $dictionaries[$slot][$id] = [...($dictionaries[$slot][$id] ?? []), ...$terms];

        return new self($dictionaries);
    }

    /**
     * A copy that also ignores the given words.
     *
     * @param list<string> $terms
     */
    public function withFillers(array $terms): self
    {
        $dictionaries = $this->dictionaries;
        $dictionaries['fillers'] = [...($dictionaries['fillers'] ?? []), ...$terms];

        return new self($dictionaries);
    }

    public function parse(string $text): ?Intent
    {
        if (mb_strlen($text, 'UTF-8') > self::MAX_LENGTH) {
            return null;
        }

        $words = TextFolder::words($text);
        $count = count($words);
        if ($count === 0 || $count > self::MAX_WORDS) {
            return null;
        }

        $found = [];
        for ($i = 0; $i < $count; $i += $length) {
            $match = null;
            for ($length = min($this->longest, $count - $i); $length >= 1; $length--) {
                $match = $this->lookup(array_slice($words, $i, $length));
                if ($match !== null) {
                    break;
                }
            }
            if ($match === null) {
                return null;
            }

            [$slot, $id] = $match;
            if ($slot === self::FILLER) {
                continue;
            }
            if (isset($found[$slot]) && $found[$slot] !== $id) {
                return null;
            }
            $found[$slot] = $id;
        }

        if ($found === []) {
            return null;
        }

        return new Intent($found['platform'] ?? null, $found['genre'] ?? null, $found['type'] ?? null, $found['sort'] ?? null);
    }

    /**
     * @param list<string> $words
     *
     * @return array{0: string, 1: string}|null
     */
    private function lookup(array $words): ?array
    {
        $phrase = implode(' ', $words);
        if (isset($this->phrases[$phrase])) {
            return $this->phrases[$phrase];
        }

        $last = (string) array_pop($words);
        foreach (self::SLOTS as $slot) {
            foreach ($this->suffixes[$slot] as $suffix) {
                if (strlen($last) <= strlen($suffix) || !str_ends_with($last, $suffix)) {
                    continue;
                }
                $base = implode(' ', [...$words, substr($last, 0, -strlen($suffix))]);
                if (isset($this->phrases[$base]) && $this->phrases[$base][0] === $slot) {
                    return $this->phrases[$base];
                }
            }
        }

        return null;
    }

    private function addPhrase(mixed $term, string $slot, string $id): void
    {
        $words = is_string($term) ? TextFolder::words($term) : [];
        if ($words === []) {
            throw new \InvalidArgumentException(sprintf('Empty or invalid term for %s "%s".', $slot, $id));
        }

        $phrase = implode(' ', $words);
        $existing = $this->phrases[$phrase] ?? null;
        if ($existing !== null && $existing !== [$slot, $id]) {
            throw new \InvalidArgumentException(sprintf(
                'Term "%s" maps to both %s and %s.',
                $phrase,
                self::describe($existing[0], $existing[1]),
                self::describe($slot, $id),
            ));
        }

        $this->phrases[$phrase] = [$slot, $id];
        $this->longest = max($this->longest, count($words));
    }

    private static function describe(string $slot, string $id): string
    {
        return $slot === self::FILLER ? 'a filler word' : $slot . ':' . $id;
    }
}
