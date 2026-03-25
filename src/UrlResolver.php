<?php

declare(strict_types=1);

namespace Defuddle;

use DOMDocument;
use DOMElement;
use DOMXPath;

class UrlResolver
{
    /**
     * Resolve all relative URLs within a DOM element to absolute URLs.
     *
     * @param DOMElement $root  Element whose descendants to process
     * @param DOMDocument $doc  Owning document (to find <base href>)
     * @param string|null $url  Page URL used as fallback base
     */
    public static function resolve(DOMElement $root, DOMDocument $doc, ?string $url): void
    {
        if (!$url) {
            return;
        }

        // Respect <base href> if present
        $baseUrl = $url;
        $xpath = new DOMXPath($doc);
        $baseNodes = $xpath->query('//base[@href]');
        if ($baseNodes && $baseNodes->length > 0) {
            /** @var DOMElement $baseEl */
            $baseEl = $baseNodes->item(0);
            $baseHref = $baseEl->getAttribute('href');
            if ($baseHref) {
                $resolved = self::resolveUrl($baseHref, $url);
                if ($resolved) {
                    $baseUrl = $resolved;
                }
            }
        }

        // href attributes (links, anchors)
        $nodes = iterator_to_array($xpath->query('.//*[@href]', $root) ?: []);
        foreach ($nodes as $el) {
            if (!($el instanceof DOMElement)) {
                continue;
            }
            $href = $el->getAttribute('href');
            if ($href && !self::isFragmentOnly($href)) {
                $el->setAttribute('href', self::resolveUrl($href, $baseUrl));
            }
        }

        // src attributes (img, script, audio, video, iframe)
        $nodes = iterator_to_array($xpath->query('.//*[@src]', $root) ?: []);
        foreach ($nodes as $el) {
            if (!($el instanceof DOMElement)) {
                continue;
            }
            $src = $el->getAttribute('src');
            if ($src) {
                $el->setAttribute('src', self::resolveUrl($src, $baseUrl));
            }
        }

        // srcset attributes
        $nodes = iterator_to_array($xpath->query('.//*[@srcset]', $root) ?: []);
        foreach ($nodes as $el) {
            if (!($el instanceof DOMElement)) {
                continue;
            }
            $srcset = $el->getAttribute('srcset');
            if ($srcset) {
                $el->setAttribute('srcset', self::resolveSrcset($srcset, $baseUrl));
            }
        }

        // poster attribute (video)
        $nodes = iterator_to_array($xpath->query('.//*[@poster]', $root) ?: []);
        foreach ($nodes as $el) {
            if (!($el instanceof DOMElement)) {
                continue;
            }
            $poster = $el->getAttribute('poster');
            if ($poster) {
                $el->setAttribute('poster', self::resolveUrl($poster, $baseUrl));
            }
        }
    }

    /**
     * Resolve a potentially relative URL against a base URL.
     *
     * @param string $url
     * @param string $base
     * @return string
     */
    public static function resolveUrl(string $url, string $base): string
    {
        $url = trim($url);

        // Skip dangerous schemes
        if (preg_match('/^(javascript|data|vbscript):/i', $url)) {
            return $url;
        }

        // Already absolute
        if (preg_match('/^[a-z][a-z0-9+\-.]*:\/\//i', $url)) {
            return $url;
        }

        // Fragment only
        if (self::isFragmentOnly($url)) {
            return $url;
        }

        $baseParts = parse_url($base);
        if (!$baseParts || !isset($baseParts['scheme'])) {
            return $url;
        }

        $scheme = $baseParts['scheme'];
        $host = $baseParts['host'] ?? '';
        $port = isset($baseParts['port']) ? ':' . $baseParts['port'] : '';
        $authority = $scheme . '://' . $host . $port;

        // Protocol-relative
        if (strpos($url, '//') === 0) {
            return $scheme . ':' . $url;
        }

        // Absolute path
        if (strpos($url, '/') === 0) {
            return $authority . $url;
        }

        // Relative path — resolve against base path's directory
        $basePath = isset($baseParts['path']) ? $baseParts['path'] : '/';
        $baseDir = rtrim(dirname($basePath), '/');

        // Handle ../ and ./
        $combined = $baseDir . '/' . $url;
        $combined = self::normalizePath($combined);

        return $authority . $combined;
    }

    /**
     * Resolve a srcset attribute value.
     * Srcset entries: "url descriptor, url descriptor, ..."
     * CDN URLs may contain commas, so we split on descriptor boundaries.
     *
     * @param string $srcset
     * @param string $base
     * @return string
     */
    public static function resolveSrcset(string $srcset, string $base): string
    {
        // Parse srcset using width/density descriptors as delimiters
        // Entry pattern: URL followed by optional descriptor (123w or 1.5x)
        $entries = [];
        $pattern = '/(.+?)\s+(\d+(?:\.\d+)?[wx])(?:,|$)/';
        $offset = 0;
        $srcset = trim($srcset);

        if (preg_match_all($pattern, $srcset, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $rawUrl = trim(ltrim($match[1], ','));
                $descriptor = $match[2];
                $resolved = self::resolveUrl($rawUrl, $base);
                $entries[] = $resolved . ' ' . $descriptor;
            }
            if (!empty($entries)) {
                return implode(', ', $entries);
            }
        }

        // Fallback: simple comma split for srcsets without descriptors
        $parts = explode(',', $srcset);
        $resolved = array_map(function ($entry) use ($base) {
            $entry = trim($entry);
            $pieces = preg_split('/\s+/', $entry, 2);
            if (!isset($pieces[0])) {
                return $entry;
            }
            $pieces[0] = self::resolveUrl($pieces[0], $base);
            return implode(' ', $pieces);
        }, $parts);

        return implode(', ', $resolved);
    }

    /**
     * Check if a URL is fragment-only (e.g. "#section").
     *
     * @param string $url
     * @return bool
     */
    private static function isFragmentOnly(string $url): bool
    {
        return strpos($url, '#') === 0;
    }

    /**
     * Normalize a path by resolving ".." and "." segments.
     *
     * @param string $path
     * @return string
     */
    private static function normalizePath(string $path): string
    {
        $parts = explode('/', $path);
        $resolved = [];
        foreach ($parts as $part) {
            if ($part === '..') {
                array_pop($resolved);
            } elseif ($part !== '.') {
                $resolved[] = $part;
            }
        }
        return implode('/', $resolved);
    }
}
