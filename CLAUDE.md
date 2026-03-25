# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Commands

```bash
# Install dependencies
composer install

# Run all tests
vendor/bin/phpunit --colors

# Run a single test class
vendor/bin/phpunit --colors tests/DefuddleTest.php

# Run a single test method
vendor/bin/phpunit --colors --filter testParsedTitleFromOgMeta

# PHP syntax check a file
php -l src/Defuddle.php
```

## Architecture

This is a PHP 7.1+ port of the JavaScript [defuddle](https://github.com/kepano/defuddle) library. It extracts the main content and structured metadata from HTML pages.

### Entry point

`Defuddle::parse()` in `src/Defuddle.php` is the only public API. It accepts a raw HTML string (and optional URL) via the constructor, then calls `parseInternal()` with a retry loop:
- If `wordCount < 200`: retry without partial selectors (only accept if 2x+ words)
- If `wordCount < 50`: retry without hidden element removal
- If `wordCount < 50`: retry without content scoring or content patterns

Each retry re-parses the raw HTML string (safer than cloning DOMDocument).

### Processing pipeline (in order)

1. `SchemaOrgExtractor` — parse `<script type="application/ld+json">` tags
2. `MetadataExtractor` — cascade: OG → Twitter Card → Schema.org → DOM heuristics
3. `ContentFinder` — try entry-point selectors in priority order, scored by `ContentScorer`
4. `SmallImageRemover` — remove `<img>`/`<svg>` elements with known dimensions < 33px
5. `HiddenRemover` — remove `display:none`, `[hidden]`, `aria-hidden="true"`, `.hidden`/`.invisible`
6. `SelectorRemover::removeExact()` — remove 200+ exact CSS selectors (nav, footer, ads, etc.)
7. `SelectorRemover::removePartial()` — remove elements whose class/id matches 330+ patterns
8. `ContentScorer::scoreAndRemove()` — heuristic removal of low-value blocks (link density, nav indicators, card grids)
9. `ContentPatternRemover` — remove breadcrumbs, author bylines, hero headers, boilerplate text
10. `Standardizer` — strip comments, normalize spaces, h1→h2, strip non-allowed attributes, remove empty elements
11. `UrlResolver` — resolve relative `href`/`src`/`srcset`/`poster` to absolute

### Key design decisions

- **CSS selectors**: `symfony/css-selector` converts CSS to XPath for `DOMXPath::query()`. Complex `:not()` selectors with wildcards are handled manually (e.g., iframe filtering by src).
- **DOM traversal safety**: Always `iterator_to_array()` before removing nodes (DOMNodeList shrinks during removal).
- **Partial selector matching**: Pre-compiled regex from all 330+ partial patterns in `Selectors::getPartialRegex()`. Tested against combined `class + id + data-test*` attribute values.
- **No Markdown conversion**: Only HTML output (unlike the JS version which supports Markdown via Turndown).
- **No site-specific extractors**: Generic extraction only (no YouTube, Twitter, Reddit special cases).

### Constants

- `src/Constants/Selectors.php` — `EXACT_SELECTORS[]` (CSS selectors) and `PARTIAL_SELECTORS[]` (substring patterns). These are ported directly from the JS `constants.ts`.
- `src/Constants/Elements.php` — Entry-point selector priority list, content indicators, nav indicators, footnote selectors, allowed HTML attributes.

### PHP-specific notes

- `DOMDocument::loadHTML()` is called with `<?xml encoding="utf-8" ?>` prefix to force UTF-8 parsing.
- `libxml_use_internal_errors(true)` suppresses HTML parse warnings.
- PHP 7 compatibility: no `str_starts_with()` — use `strpos($s, $prefix) === 0`.
- PHP has no `innerHTML` — use `$doc->saveHTML($child)` loop over `childNodes`.
