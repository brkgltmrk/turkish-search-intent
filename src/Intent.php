<?php

declare(strict_types=1);

namespace Brkgltmrk\TurkishSearchIntent;

/**
 * A structured search intent. Every field is a dictionary id or null.
 * At least one field is always set.
 */
final class Intent implements \JsonSerializable
{
    public function __construct(
        public readonly ?string $platform = null,
        public readonly ?string $genre = null,
        public readonly ?string $type = null,
        public readonly ?string $sort = null,
    ) {}

    /**
     * @return array{platform: ?string, genre: ?string, type: ?string, sort: ?string}
     */
    public function toArray(): array
    {
        return [
            'platform' => $this->platform,
            'genre' => $this->genre,
            'type' => $this->type,
            'sort' => $this->sort,
        ];
    }

    /**
     * @return array{platform: ?string, genre: ?string, type: ?string, sort: ?string}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
