# turkish-search-intent

[![CI](https://github.com/brkgltmrk/turkish-search-intent/actions/workflows/ci.yml/badge.svg)](https://github.com/brkgltmrk/turkish-search-intent/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

> **Türkçe özet:** "netflix korku", "en iyi bilim kurgu dizileri", "amazon komedi filmleri" gibi serbest Türkçe aramaları `{platform, genre, type, sort}` yapısına çevirir. Platform, tür ve eş anlamlı sözlükleri ayrı JSON dosyalarındadır, kolayca genişletilir. Tanımadığı bir kelime varsa tahmin yürütmez, `null` döner. PHP paketi ve aynı mantıkla çalışan küçük bir JavaScript portu içerir; ikisi de aynı test vakalarıyla doğrulanır.

Turns short, free-text Turkish searches into a structured intent, in PHP and JavaScript:

| Input | Intent |
| --- | --- |
| `netflix korku` | `{platform: "netflix", genre: "horror"}` |
| `en iyi bilim kurgu dizileri` | `{genre: "science-fiction", type: "series", sort: "rating"}` |
| `amazon komedi filmleri` | `{platform: "prime-video", genre: "comedy", type: "movie"}` |
| `Netflix'teki en yeni diziler` | `{platform: "netflix", type: "series", sort: "newest"}` |
| `netflix'te en yeni Türk dizileri` | `null`: "türk" is not in the dictionaries |

Fields that are not mentioned are `null`. The parser is deliberately strict: **every word must be explained by the dictionaries**, otherwise the result is `null`. A wrong match is worse than no match: callers can fall back to normal full-text search.

## Installation

```bash
composer require brkgltmrk/turkish-search-intent   # PHP 8.1+
npm install turkish-search-intent                  # Node.js 20.10+ or a bundler
```

Until the packages are on Packagist and npm, install from GitHub: `composer config repositories.tsi vcs https://github.com/brkgltmrk/turkish-search-intent` followed by `composer require brkgltmrk/turkish-search-intent:^0.1`, or `npm install github:brkgltmrk/turkish-search-intent#v0.1.0`.

## Usage

```php
use Brkgltmrk\TurkishSearchIntent\IntentParser;

$parser = IntentParser::create();                      // bundled data/
$intent = $parser->parse('en iyi bilim kurgu dizileri');
$intent?->toArray();  // ['platform' => null, 'genre' => 'science-fiction', 'type' => 'series', 'sort' => 'rating']
$parser->parse('Yüzüklerin Efendisi');                 // null → run a normal search

$custom = $parser->withTerms('platform', 'netflix', ['nflx']);
```

```js
import { parse, createParser, dictionaries } from 'turkish-search-intent';

parse('amazon komedi filmleri');  // { platform: 'prime-video', genre: 'comedy', type: 'movie', sort: null }
const parser = createParser(dictionaries).withTerms('genre', 'horror', ['dehşet']);
```

## How it works

1. **Fold.** Drop apostrophe suffixes (`Netflix'teki` → `Netflix`), fold Turkish letters and case (`İ/I/ı → i`, `ş → s`, …), turn punctuation and emoji into spaces.
2. **Match.** At each word, take the longest dictionary phrase that fits (`bilim kurgu` before `bilim`). The last word of a phrase may carry a suffix listed for that field (`dizi`+`leri`, `netflix`+`te`, `aksiyon`+`lu`).
3. **Decide.** Filler words (`izle`, `öner`, `bana` …) are skipped. If a word is unknown, if one field gets two different values (`netflix amazon`), or if no field is set, the result is `null`.

## Dictionaries

All vocabulary lives in [`data/`](data) as plain JSON: id → list of terms. Terms are folded when loaded, so write them in natural Turkish.

| File | Content |
| --- | --- |
| `platforms.json` | `netflix`, `prime-video`, `disney-plus`, `hbo-max`, `apple-tv-plus`, `mubi`, `exxen`, `gain`, `tabii`, `tod`, `youtube` |
| `genres.json` | 19 genres, e.g. `horror`, `comedy`, `science-fiction`, `documentary`, `anime` |
| `types.json` | `movie`, `series` |
| `sort.json` | `rating`, `popular`, `newest` |
| `fillers.json` | Words that carry no meaning here (`izle`, `öner`, `bana`, …) |
| `suffixes.json` | Allowed endings per field (`leri`, `te`, `lu`, …) |

Add terms by editing the files (and send a pull request!), by loading your own copy with `IntentParser::fromDirectory($dir)`, or at runtime with `withTerms()` / `withFillers()`. A term that would map to two different values throws an exception when the parser is built, so the dictionaries cannot silently contradict each other.

## API

| PHP | JavaScript | Description |
| --- | --- | --- |
| `IntentParser::create()` | `parse(text)` / default export | Parser with the bundled dictionaries (memoised). |
| `IntentParser::fromDirectory(string $dir)` | – | Loads the JSON files from a directory; `fillers.json` and `suffixes.json` are optional. |
| `new IntentParser(array $dicts)` | `createParser(dicts)` | Keys: `platform`, `genre`, `type`, `sort`, `fillers`, `suffixes`. Throws on malformed or conflicting terms. |
| `->parse(string $text): ?Intent` | `.parse(text): Intent \| null` | Intent or `null`. |
| `->withTerms($slot, $id, $terms)` | `.withTerms(slot, id, terms)` | New parser with extra terms; the original is unchanged. |
| `->withFillers($terms)` | `.withFillers(terms)` | New parser that also ignores these words. |
| `Intent` (`platform`, `genre`, `type`, `sort`, `toArray()`, JSON-serialisable) | plain object | |
| `TextFolder::fold(string)` | `fold(text)` | The normalisation used for matching. |
| – | `dictionaries` | The bundled dictionaries (frozen). |
| – | `turkish-search-intent/core` | Parser without bundled data and without JSON imports, for browsers without a bundler. |

## Limitations

- **Exact words only.** Typos are not tolerated: `netfix` gives `null`. Use a fuzzy matcher such as [turkish-fuzzy-search](https://github.com/brkgltmrk/turkish-fuzzy-search) first if you need that.
- **One value per field.** `aksiyon ve macera` (two genres) returns `null`.
- **Four fields only.** Years, countries, actors and ratings like "IMDb 8+" are not understood and make the result `null`.
- **Short inputs.** More than 32 words or 1 000 characters returns `null`.
- **Generic suffix rules.** Endings are matched per field, without vowel harmony, so a few non-words (`korkulı`) are accepted too.
- **Accents in other languages.** Without `ext-intl` (or the Symfony polyfill), PHP keeps accents such as `é`, while JavaScript always removes them. The bundled dictionaries use Turkish and ASCII letters only, where both behave the same.

## License

[MIT](LICENSE) © Burak Gültomruk
