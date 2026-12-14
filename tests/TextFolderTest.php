<?php

declare(strict_types=1);

namespace Brkgltmrk\TurkishSearchIntent\Tests;

use Brkgltmrk\TurkishSearchIntent\TextFolder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TextFolderTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function cases(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'dotted capital I' => ['NETFLİX', 'netflix'];
        yield 'dotless capital I' => ['KIRMIZI', 'kirmizi'];
        yield 'turkish letters' => ['Şğüöçı ŞĞÜÖÇİ', 'sguoci sguoci'];
        yield 'apostrophe suffix' => ["Netflix'teki", 'netflix'];
        yield 'typographic apostrophe' => ['Prime Video’da', 'prime video'];
        yield 'hyphen' => ['bilim-kurgu', 'bilim kurgu'];
        yield 'emoji' => ['🔥korku🔥', 'korku'];
        yield 'spaces' => ["  en \t iyi\n", 'en iyi'];
    }

    #[DataProvider('cases')]
    public function testFold(string $input, string $expected): void
    {
        self::assertSame($expected, TextFolder::fold($input));
    }

    public function testWords(): void
    {
        self::assertSame(['en', 'iyi', 'diziler'], TextFolder::words('En İyi Diziler!'));
        self::assertSame([], TextFolder::words('...'));
    }
}
