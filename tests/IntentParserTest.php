<?php

declare(strict_types=1);

namespace Brkgltmrk\TurkishSearchIntent\Tests;

use Brkgltmrk\TurkishSearchIntent\Intent;
use Brkgltmrk\TurkishSearchIntent\IntentParser;
use PHPUnit\Framework\TestCase;

final class IntentParserTest extends TestCase
{
    private static function minimal(): IntentParser
    {
        return new IntentParser([
            'platform' => ['netflix' => ['Netflix']],
            'genre' => ['horror' => ['korku'], 'science-fiction' => ['bilim kurgu']],
            'type' => ['movie' => ['film']],
            'fillers' => ['izle'],
            'suffixes' => ['type' => ['ler', 'leri'], 'platform' => ['te']],
        ]);
    }

    public function testCreateIsMemoised(): void
    {
        self::assertSame(IntentParser::create(), IntentParser::create());
    }

    public function testParseReturnsIntent(): void
    {
        $intent = self::minimal()->parse('Netflix bilim kurgu filmleri izle');

        self::assertInstanceOf(Intent::class, $intent);
        self::assertSame('netflix', $intent->platform);
        self::assertSame('science-fiction', $intent->genre);
        self::assertSame('movie', $intent->type);
        self::assertNull($intent->sort);
    }

    public function testIntentSerialisesToJson(): void
    {
        $intent = self::minimal()->parse('netflix korku');

        self::assertSame(
            '{"platform":"netflix","genre":"horror","type":null,"sort":null}',
            json_encode($intent, JSON_THROW_ON_ERROR),
        );
    }

    public function testSuffixOnlyAppliesToItsOwnSlot(): void
    {
        // "te" is a platform suffix, so "korkute" must not become horror.
        self::assertNull(self::minimal()->parse('korkute'));
        self::assertSame('netflix', self::minimal()->parse('netflixte')?->platform);
    }

    public function testSuffixNeedsANonEmptyBase(): void
    {
        self::assertNull(self::minimal()->parse('ler'));
    }

    public function testWithTermsAddsSynonymsWithoutChangingOriginal(): void
    {
        $base = self::minimal();
        $extended = $base->withTerms('platform', 'netflix', ['nflx'])->withTerms('genre', 'comedy', ['komedi']);

        self::assertSame('netflix', $extended->parse('nflx komedi')?->platform);
        self::assertSame('comedy', $extended->parse('nflx komedi')?->genre);
        self::assertNull($base->parse('nflx'));
    }

    public function testWithFillers(): void
    {
        $parser = self::minimal()->withFillers(['lütfen']);

        self::assertSame('horror', $parser->parse('korku LÜTFEN')?->genre);
    }

    public function testWithTermsRejectsUnknownSlot(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        self::minimal()->withTerms('year', '2024', ['2024']);
    }

    public function testConflictingTermsAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Term "korku" maps to both genre:horror and type:movie');

        new IntentParser(['genre' => ['horror' => ['Korku']], 'type' => ['movie' => ['KORKU']]]);
    }

    public function testFillerConflictIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('a filler word');

        new IntentParser(['genre' => ['horror' => ['korku']], 'fillers' => ['korku']]);
    }

    public function testDuplicateTermForSameValueIsAllowed(): void
    {
        $parser = new IntentParser(['genre' => ['horror' => ['korku', 'KORKU', 'Korku!']]]);

        self::assertSame('horror', $parser->parse('korku')?->genre);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function malformedDictionaries(): iterable
    {
        yield 'unknown dictionary' => [['year' => []]];
        yield 'list instead of map' => [['genre' => [['korku']]]];
        yield 'terms not a list' => [['genre' => ['horror' => 'korku']]];
        yield 'empty term' => [['genre' => ['horror' => ['']]]];
        yield 'emoji-only term' => [['genre' => ['horror' => ['👻']]]];
        yield 'non-string term' => [['genre' => ['horror' => [42]]]];
        yield 'two-word suffix' => [['suffixes' => ['genre' => ['le ri']]]];
    }

    /**
     * @param array<string, mixed> $dictionaries
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('malformedDictionaries')]
    public function testMalformedDictionariesAreRejected(array $dictionaries): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new IntentParser($dictionaries);
    }

    public function testFromDirectoryRequiresSlotFiles(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('platforms.json');

        IntentParser::fromDirectory(sys_get_temp_dir() . '/does-not-exist-' . bin2hex(random_bytes(4)));
    }

    public function testFromDirectoryRejectsInvalidJson(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tsi-' . bin2hex(random_bytes(4));
        mkdir($directory);
        foreach (['platforms', 'genres', 'types', 'sort'] as $name) {
            file_put_contents("$directory/$name.json", $name === 'genres' ? '{"horror": [' : '{}');
        }

        try {
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage('genres.json');
            IntentParser::fromDirectory($directory);
        } finally {
            array_map('unlink', glob("$directory/*.json") ?: []);
            rmdir($directory);
        }
    }

    public function testFromDirectoryWithoutOptionalFiles(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tsi-' . bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents("$directory/platforms.json", '{"netflix": ["netflix"]}');
        foreach (['genres', 'types', 'sort'] as $name) {
            file_put_contents("$directory/$name.json", '{}');
        }

        try {
            self::assertSame('netflix', IntentParser::fromDirectory($directory)->parse('netflix')?->platform);
        } finally {
            array_map('unlink', glob("$directory/*.json") ?: []);
            rmdir($directory);
        }
    }

    public function testThirtyTwoWordsAreAllowedButNotMore(): void
    {
        $parser = IntentParser::create();

        self::assertNotNull($parser->parse(str_repeat('korku ', IntentParser::MAX_WORDS)));
        self::assertNull($parser->parse(str_repeat('korku ', IntentParser::MAX_WORDS + 1)));
    }

    public function testVeryLongTextIsRejectedQuickly(): void
    {
        $start = microtime(true);
        $result = IntentParser::create()->parse(str_repeat('netflix korku ', 200_000));

        self::assertNull($result);
        self::assertLessThan(1.0, microtime(true) - $start);
    }

    public function testInvalidUtf8(): void
    {
        self::assertSame('horror', IntentParser::create()->parse("korku \xFF\xFE")?->genre);
    }

    public function testBundledDictionariesLoad(): void
    {
        // Constructing validates every term for conflicts.
        $parser = IntentParser::fromDirectory(dirname(__DIR__) . '/data');

        self::assertSame('netflix', $parser->parse('netflix')?->platform);
    }
}
