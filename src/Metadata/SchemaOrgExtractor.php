<?php

declare(strict_types=1);

namespace Defuddle\Metadata;

use DOMDocument;
use DOMXPath;

class SchemaOrgExtractor
{
    /**
     * Extract Schema.org JSON-LD data from a document.
     * Returns an array of schema items, or null if none found.
     *
     * @param DOMDocument $doc
     * @return array|null
     */
    public static function extract(DOMDocument $doc): ?array
    {
        $xpath = new DOMXPath($doc);
        $scripts = $xpath->query('//script[@type="application/ld+json"]');

        if (!$scripts || $scripts->length === 0) {
            return null;
        }

        $items = [];

        foreach ($scripts as $script) {
            $jsonContent = $script->textContent ?? '';
            if (trim($jsonContent) === '') {
                continue;
            }

            $parsed = self::parseJsonLd($jsonContent);
            if ($parsed === null) {
                continue;
            }

            // Flatten @graph arrays
            if (isset($parsed['@graph']) && is_array($parsed['@graph'])) {
                foreach ($parsed['@graph'] as $item) {
                    $items[] = self::decodeStrings($item);
                }
            } elseif (is_array($parsed) && isset($parsed[0])) {
                foreach ($parsed as $item) {
                    $items[] = self::decodeStrings($item);
                }
            } else {
                $items[] = self::decodeStrings($parsed);
            }
        }

        return empty($items) ? null : $items;
    }

    /**
     * Parse a JSON-LD string, stripping comments and CDATA wrappers.
     *
     * @param string $content
     * @return array|null
     */
    private static function parseJsonLd(string $content): ?array
    {
        // Strip block comments /* ... */
        $content = preg_replace('/\/\*[\s\S]*?\*\//', '', $content) ?? $content;

        // Strip line comments // ...
        $content = preg_replace('/^\s*\/\/.*$/m', '', $content) ?? $content;

        // Strip CDATA wrappers
        $content = preg_replace('/^\s*\/\/<!\[CDATA\[|\]\]>\/\/\s*$/m', '', $content) ?? $content;
        $content = preg_replace('/^\s*<!\[CDATA\[([\s\S]*?)\]\]>\s*$/', '$1', trim($content));

        $content = trim($content);
        if ($content === '') {
            return null;
        }

        $data = json_decode($content, true);
        if (!is_array($data)) {
            return null;
        }

        return $data;
    }

    /**
     * Recursively decode HTML entities in all string values.
     *
     * @param mixed $item
     * @return mixed
     */
    private static function decodeStrings($item)
    {
        if (is_string($item)) {
            return html_entity_decode($item, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        if (is_array($item)) {
            $result = [];
            foreach ($item as $key => $value) {
                $result[$key] = self::decodeStrings($value);
            }
            return $result;
        }

        return $item;
    }

    /**
     * Get a property value from schema.org data using a dot-notation path.
     * Supports: "author.name", "author.0.name", etc.
     *
     * @param array|null $data
     * @param string     $path  Dot-separated property path
     * @return mixed
     */
    public static function getProperty(?array $data, string $path)
    {
        if ($data === null) {
            return null;
        }

        $parts = explode('.', $path);
        $current = $data;

        foreach ($parts as $part) {
            if (!is_array($current)) {
                return null;
            }

            if (isset($current[$part])) {
                $current = $current[$part];
            } elseif (is_numeric($part) && isset($current[(int) $part])) {
                $current = $current[(int) $part];
            } else {
                return null;
            }
        }

        return $current;
    }

    /**
     * Find the first schema item of the given type(s).
     *
     * @param array|null  $items     Schema.org items
     * @param string|array $type     @type value(s) to match
     * @return array|null
     */
    public static function findByType(?array $items, $type): ?array
    {
        if ($items === null) {
            return null;
        }

        $types = is_array($type) ? $type : [$type];

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $itemType = $item['@type'] ?? '';
            if (in_array($itemType, $types, true)) {
                return $item;
            }
        }

        return null;
    }
}
