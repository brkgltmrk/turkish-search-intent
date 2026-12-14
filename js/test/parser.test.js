import { describe, test } from 'node:test';
import assert from 'node:assert/strict';
import defaultParser, { parse, createParser, dictionaries, fold, words, MAX_WORDS } from '../src/index.js';
import * as core from '../src/core.js';

const minimal = () =>
  createParser({
    platform: { netflix: ['Netflix'] },
    genre: { horror: ['korku'], 'science-fiction': ['bilim kurgu'] },
    type: { movie: ['film'] },
    fillers: ['izle'],
    suffixes: { type: ['ler', 'leri'], platform: ['te'] },
  });

describe('fold', () => {
  const cases = [
    ['', ''],
    ['NETFLİX', 'netflix'],
    ['KIRMIZI', 'kirmizi'],
    ['Şğüöçı ŞĞÜÖÇİ', 'sguoci sguoci'],
    ["Netflix'teki", 'netflix'],
    ['Prime Video’da', 'prime video'],
    ['bilim-kurgu', 'bilim kurgu'],
    ['🔥korku🔥', 'korku'],
    ['  en \t iyi\n', 'en iyi'],
  ];
  for (const [input, expected] of cases) {
    test(JSON.stringify(input), () => assert.equal(fold(input), expected));
  }

  test('non-strings fold to empty', () => {
    assert.equal(fold(undefined), '');
    assert.equal(fold(42), '');
  });

  test('lone surrogates do not throw', () => {
    assert.equal(fold('korku \uD800'), 'korku');
  });

  test('words', () => {
    assert.deepEqual(words('En İyi Diziler!'), ['en', 'iyi', 'diziler']);
    assert.deepEqual(words('...'), []);
  });
});

describe('parse', () => {
  test('returns all four fields', () => {
    assert.deepEqual(minimal().parse('Netflix bilim kurgu filmleri izle'), {
      platform: 'netflix',
      genre: 'science-fiction',
      type: 'movie',
      sort: null,
    });
  });

  test('default export and named parse agree', () => {
    assert.deepEqual(defaultParser.parse('netflix korku'), parse('netflix korku'));
  });

  test('suffix only applies to its own slot', () => {
    assert.equal(minimal().parse('korkute'), null);
    assert.equal(minimal().parse('netflixte')?.platform, 'netflix');
  });

  test('suffix needs a non-empty base', () => {
    assert.equal(minimal().parse('ler'), null);
  });

  test('non-string input', () => {
    assert.equal(parse(null), null);
    assert.equal(parse(undefined), null);
    assert.equal(parse(['netflix']), null);
  });

  test('32 words are allowed but not more', () => {
    assert.notEqual(parse('korku '.repeat(MAX_WORDS)), null);
    assert.equal(parse('korku '.repeat(MAX_WORDS + 1)), null);
  });

  test('very long text is rejected quickly', () => {
    const start = performance.now();
    assert.equal(parse('netflix korku '.repeat(200_000)), null);
    assert.ok(performance.now() - start < 1000);
  });

  test('length limit counts characters, not UTF-16 units', () => {
    // 500 emoji = 1000 UTF-16 units but 500 characters: still allowed, and nothing to match.
    assert.equal(parse('🎬'.repeat(500)), null);
    assert.deepEqual(parse('korku ' + '🎬'.repeat(500)), { platform: null, genre: 'horror', type: null, sort: null });
  });
});

describe('dictionaries', () => {
  test('bundled dictionaries are exported and frozen', () => {
    assert.ok(Object.isFrozen(dictionaries));
    assert.deepEqual(dictionaries.platform.netflix, ['netflix']);
  });

  test('withTerms adds synonyms without changing the original', () => {
    const base = minimal();
    const extended = base.withTerms('platform', 'netflix', ['nflx']).withTerms('genre', 'comedy', ['komedi']);

    assert.deepEqual(extended.parse('nflx komedi'), { platform: 'netflix', genre: 'comedy', type: null, sort: null });
    assert.equal(base.parse('nflx'), null);
  });

  test('withFillers', () => {
    assert.equal(minimal().withFillers(['lütfen']).parse('korku LÜTFEN')?.genre, 'horror');
  });

  test('withTerms rejects unknown slot', () => {
    assert.throws(() => minimal().withTerms('year', '2024', ['2024']), TypeError);
  });

  test('conflicting terms are rejected', () => {
    assert.throws(
      () => core.createParser({ genre: { horror: ['Korku'] }, type: { movie: ['KORKU'] } }),
      { message: 'Term "korku" maps to both genre:horror and type:movie.' },
    );
  });

  test('filler conflict is rejected', () => {
    assert.throws(() => createParser({ genre: { horror: ['korku'] }, fillers: ['korku'] }), /a filler word/);
  });

  test('duplicate term for the same value is allowed', () => {
    assert.equal(createParser({ genre: { horror: ['korku', 'KORKU', 'Korku!'] } }).parse('korku')?.genre, 'horror');
  });

  const malformed = {
    'not an object': null,
    'unknown dictionary': { year: {} },
    'array instead of map': { genre: [['korku']] },
    'terms not a list': { genre: { horror: 'korku' } },
    'empty term': { genre: { horror: [''] } },
    'emoji-only term': { genre: { horror: ['👻'] } },
    'non-string term': { genre: { horror: [42] } },
    'two-word suffix': { suffixes: { genre: ['le ri'] } },
  };
  for (const [name, dicts] of Object.entries(malformed)) {
    test(`rejects ${name}`, () => assert.throws(() => createParser(dicts), TypeError));
  }
});
