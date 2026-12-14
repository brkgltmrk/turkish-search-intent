// JavaScript port of src/IntentParser.php and src/TextFolder.php.
// Both are tested against fixtures/cases.json; keep them in sync.
// This module has no JSON imports, so it works in any browser as is.

export const SLOTS = Object.freeze(['platform', 'genre', 'type', 'sort']);
export const MAX_WORDS = 32;
export const MAX_LENGTH = 1000;

const FILLER = 'filler';

const FOLD_MAP = {
  İ: 'i', I: 'i', ı: 'i', Î: 'i', î: 'i',
  Ş: 's', ş: 's',
  Ğ: 'g', ğ: 'g',
  Ü: 'u', ü: 'u', Û: 'u', û: 'u',
  Ö: 'o', ö: 'o',
  Ç: 'c', ç: 'c',
  Â: 'a', â: 'a',
};

/**
 * "Netflix'teki EN İYİ Bilim-Kurgu 🎬" → "netflix en iyi bilim kurgu".
 * @param {string} text
 * @returns {string}
 */
export function fold(text) {
  if (typeof text !== 'string' || text === '') {
    return '';
  }

  let s = typeof text.toWellFormed === 'function' ? text.toWellFormed() : text;
  s = s.replace(/['’‘`´]\p{L}*/gu, '');
  s = s.replace(/[İIıÎîŞşĞğÜüÛûÖöÇçÂâ]/g, (c) => FOLD_MAP[c]);
  s = s.toLowerCase().normalize('NFD').replace(/\p{M}+/gu, '');

  return s.replace(/[^\p{L}\p{N}]+/gu, ' ').trim();
}

/**
 * @param {string} text
 * @returns {string[]}
 */
export function words(text) {
  const folded = fold(text);
  return folded === '' ? [] : folded.split(' ');
}

/** Characters, not UTF-16 code units, to match PHP's mb_strlen(). */
function charLength(text) {
  let n = 0;
  // eslint-disable-next-line no-unused-vars
  for (const _ of text) {
    n++;
    if (n > MAX_LENGTH) break;
  }
  return n;
}

function fail(message) {
  throw new TypeError(message);
}

const isPlainObject = (v) => v !== null && typeof v === 'object' && !Array.isArray(v);

/**
 * @typedef {{platform: string|null, genre: string|null, type: string|null, sort: string|null}} Intent
 * @typedef {{
 *   platform?: Record<string, string[]>, genre?: Record<string, string[]>,
 *   type?: Record<string, string[]>, sort?: Record<string, string[]>,
 *   fillers?: string[], suffixes?: Record<string, string[]>
 * }} Dictionaries
 */

/**
 * @param {Dictionaries} dictionaries
 * @returns {{
 *   parse(text: string): Intent|null,
 *   withTerms(slot: string, id: string, terms: string[]): ReturnType<typeof createParser>,
 *   withFillers(terms: string[]): ReturnType<typeof createParser>
 * }}
 */
export function createParser(dictionaries) {
  if (!isPlainObject(dictionaries)) {
    fail('Dictionaries must be an object.');
  }
  for (const key of Object.keys(dictionaries)) {
    if (!SLOTS.includes(key) && key !== 'fillers' && key !== 'suffixes') {
      fail(`Unknown dictionary "${key}".`);
    }
  }

  /** @type {Map<string, [string, string]>} */
  const phrases = new Map();
  let longest = 1;

  const describe = (slot, id) => (slot === FILLER ? 'a filler word' : `${slot}:${id}`);

  const addPhrase = (term, slot, id) => {
    const ws = typeof term === 'string' ? words(term) : [];
    if (ws.length === 0) {
      fail(`Empty or invalid term for ${slot} "${id}".`);
    }
    const phrase = ws.join(' ');
    const existing = phrases.get(phrase);
    if (existing && (existing[0] !== slot || existing[1] !== id)) {
      fail(`Term "${phrase}" maps to both ${describe(...existing)} and ${describe(slot, id)}.`);
    }
    phrases.set(phrase, [slot, id]);
    longest = Math.max(longest, ws.length);
  };

  for (const slot of SLOTS) {
    const values = dictionaries[slot] ?? {};
    if (!isPlainObject(values)) {
      fail(`Dictionary "${slot}" must map ids to lists of terms.`);
    }
    for (const [id, terms] of Object.entries(values)) {
      if (id === '' || !Array.isArray(terms)) {
        fail(`Dictionary "${slot}" must map ids to lists of terms.`);
      }
      for (const term of terms) {
        addPhrase(term, slot, id);
      }
    }
  }

  for (const term of dictionaries.fillers ?? []) {
    addPhrase(term, FILLER, '');
  }

  /** @type {Record<string, string[]>} */
  const suffixes = {};
  for (const slot of SLOTS) {
    const set = new Set();
    for (const suffix of dictionaries.suffixes?.[slot] ?? []) {
      const folded = typeof suffix === 'string' ? fold(suffix) : '';
      if (folded === '' || folded.includes(' ')) {
        fail(`Invalid suffix for "${slot}".`);
      }
      set.add(folded);
    }
    // Longest first, then code-unit order: the same order as the PHP port.
    suffixes[slot] = [...set].sort((a, b) => b.length - a.length || (a < b ? -1 : a > b ? 1 : 0));
  }

  const lookup = (ws) => {
    const phrase = ws.join(' ');
    const exact = phrases.get(phrase);
    if (exact) {
      return exact;
    }
    const last = ws[ws.length - 1];
    const head = ws.slice(0, -1);
    for (const slot of SLOTS) {
      for (const suffix of suffixes[slot]) {
        if (last.length <= suffix.length || !last.endsWith(suffix)) {
          continue;
        }
        const base = [...head, last.slice(0, -suffix.length)].join(' ');
        const match = phrases.get(base);
        if (match && match[0] === slot) {
          return match;
        }
      }
    }
    return null;
  };

  const parse = (text) => {
    if (typeof text !== 'string' || charLength(text) > MAX_LENGTH) {
      return null;
    }
    const ws = words(text);
    const count = ws.length;
    if (count === 0 || count > MAX_WORDS) {
      return null;
    }

    const found = {};
    let i = 0;
    while (i < count) {
      let match = null;
      let length = Math.min(longest, count - i);
      for (; length >= 1; length--) {
        match = lookup(ws.slice(i, i + length));
        if (match) break;
      }
      if (!match) {
        return null;
      }
      i += length;

      const [slot, id] = match;
      if (slot === FILLER) {
        continue;
      }
      if (slot in found && found[slot] !== id) {
        return null;
      }
      found[slot] = id;
    }

    if (Object.keys(found).length === 0) {
      return null;
    }
    return {
      platform: found.platform ?? null,
      genre: found.genre ?? null,
      type: found.type ?? null,
      sort: found.sort ?? null,
    };
  };

  const withTerms = (slot, id, terms) => {
    if (!SLOTS.includes(slot)) {
      fail(`Unknown slot "${slot}".`);
    }
    const current = dictionaries[slot] ?? {};
    return createParser({
      ...dictionaries,
      [slot]: { ...current, [id]: [...(current[id] ?? []), ...terms] },
    });
  };

  const withFillers = (terms) =>
    createParser({ ...dictionaries, fillers: [...(dictionaries.fillers ?? []), ...terms] });

  return Object.freeze({ parse, withTerms, withFillers });
}
