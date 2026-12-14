// Entry point with the bundled Turkish dictionaries.
// Needs JSON module support (Node.js >= 20.10, Vite, webpack 5, esbuild, Rollup with the JSON plugin).
// For a browser without a bundler, import './core.js' and pass your own dictionaries.

import platform from '../../data/platforms.json' with { type: 'json' };
import genre from '../../data/genres.json' with { type: 'json' };
import type from '../../data/types.json' with { type: 'json' };
import sort from '../../data/sort.json' with { type: 'json' };
import fillers from '../../data/fillers.json' with { type: 'json' };
import suffixes from '../../data/suffixes.json' with { type: 'json' };
import { createParser } from './core.js';

export { createParser, fold, words, SLOTS, MAX_WORDS, MAX_LENGTH } from './core.js';

/** The bundled dictionaries, as read from data/. */
export const dictionaries = Object.freeze({ platform, genre, type, sort, fillers, suffixes });

const defaultParser = createParser(dictionaries);

/**
 * Parses a Turkish search with the bundled dictionaries.
 * @param {string} text
 * @returns {import('./core.js').Intent | null}
 */
export function parse(text) {
  return defaultParser.parse(text);
}

export default defaultParser;
