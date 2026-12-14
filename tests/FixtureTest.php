<?php

declare(strict_types=1);

namespace Brkgltmrk\TurkishSearchIntent\Tests;

use Brkgltmrk\TurkishSearchIntent\IntentParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The same cases run against the JavaScript port (js/test/fixtures.test.js),
 * so both implementations cannot drift apart.
 */
final class FixtureTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?array<string, ?string>}>
     */
    public static function cases(): iterable
    {
        $json = (string) file_get_contents(dirname(__DIR__) . '/fixtures/cases.json');
        foreach (json_decode($json, true, 8, JSON_THROW_ON_ERROR) as $case) {
            yield json_encode($case['input'], JSON_UNESCAPED_UNICODE) => [$case['input'], $case['expected']];
        }
    }

    /**
     * @param array<string, ?string>|null $expected
     */
    #[DataProvider('cases')]
    public function testFixture(string $input, ?array $expected): void
    {
        self::assertSame($expected, IntentParser::create()->parse($input)?->toArray());
    }
}
