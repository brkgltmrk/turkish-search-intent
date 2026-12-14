import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { parse } from '../src/index.js';

// Same cases as tests/FixtureTest.php.
const cases = JSON.parse(readFileSync(new URL('../../fixtures/cases.json', import.meta.url), 'utf8'));

for (const { input, expected } of cases) {
  test(`fixture ${JSON.stringify(input)}`, () => {
    assert.deepEqual(parse(input), expected);
  });
}
