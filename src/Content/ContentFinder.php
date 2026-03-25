<?php

declare(strict_types=1);

namespace Defuddle\Content;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Symfony\Component\CssSelector\CssSelectorConverter;
use Defuddle\Constants\Elements;

class ContentFinder
{
    /** @var CssSelectorConverter */
    private static $converter = null;

    private static function getConverter(): CssSelectorConverter
    {
        if (self::$converter === null) {
            self::$converter = new CssSelectorConverter();
        }
        return self::$converter;
    }

    /**
     * Find the main content element in a document.
     *
     * @param DOMDocument $doc
     * @return DOMElement|null
     */
    public static function find(DOMDocument $doc): ?DOMElement
    {
        $xpath = new DOMXPath($doc);
        $converter = self::getConverter();
        $selectors = Elements::ENTRY_POINT_SELECTORS;
        $selectorCount = count($selectors);

        $candidates = [];

        foreach ($selectors as $index => $selector) {
            try {
                $xpathExpr = $converter->toXPath($selector);
                $nodes = $xpath->query($xpathExpr);
                if (!$nodes) {
                    continue;
                }

                foreach ($nodes as $node) {
                    if (!($node instanceof DOMElement)) {
                        continue;
                    }

                    // Base score: earlier selectors in priority list get higher score
                    $baseScore = ($selectorCount - $index) * 40;
                    $contentScore = ContentScorer::scoreElement($node);
                    $totalScore = $baseScore + $contentScore;

                    $candidates[] = [
                        'element'       => $node,
                        'score'         => $totalScore,
                        'selectorIndex' => $index,
                    ];
                }
            } catch (\Exception $e) {
                // Skip unsupported selectors
            }
        }

        if (empty($candidates)) {
            // Fallback: score all block elements
            return self::findByScoring($doc);
        }

        // Sort by score descending
        usort($candidates, function ($a, $b) {
            return $b['score'] <=> $a['score'];
        });

        $top = $candidates[0];

        // If top candidate is <body>, prefer a well-scored specific child
        if (strtolower($top['element']->tagName) === 'body' && count($candidates) > 1) {
            $tableContent = self::findTableBasedContent($doc);
            if ($tableContent) {
                return $tableContent;
            }
        }

        // Prefer more-specific child over generic parent
        $best = $top;
        foreach ($candidates as $child) {
            if ($child === $top) {
                continue;
            }

            // Child must have higher-priority selector (lower index) than current best
            if ($child['selectorIndex'] >= $best['selectorIndex']) {
                continue;
            }

            // Child must be contained within best (or top)
            if (!self::domContains($top['element'], $child['element'])) {
                continue;
            }

            // Child must have meaningful content
            $childWords = ContentScorer::countWords($child['element']->textContent ?? '');
            if ($childWords <= 50) {
                continue;
            }

            // Don't prefer child if multiple siblings match the same selector (listing page)
            $siblingsAtIndex = 0;
            foreach ($candidates as $c) {
                if ($c['selectorIndex'] === $child['selectorIndex']
                    && self::domContains($top['element'], $c['element'])) {
                    $siblingsAtIndex++;
                    if ($siblingsAtIndex > 1) {
                        break;
                    }
                }
            }
            if ($siblingsAtIndex > 1) {
                continue;
            }

            $best = $child;
        }

        return $best['element'];
    }

    /**
     * Fallback: score all block elements and return the highest-scoring one.
     *
     * @param DOMDocument $doc
     * @return DOMElement|null
     */
    private static function findByScoring(DOMDocument $doc): ?DOMElement
    {
        $tags = explode(',', Elements::BLOCK_ELEMENTS_SELECTOR);
        $candidates = [];

        foreach ($tags as $tag) {
            $elements = $doc->getElementsByTagName(trim($tag));
            foreach ($elements as $el) {
                if (!($el instanceof DOMElement)) {
                    continue;
                }
                $score = ContentScorer::scoreElement($el);
                if ($score > 0) {
                    $candidates[] = ['element' => $el, 'score' => $score];
                }
            }
        }

        if (empty($candidates)) {
            return $doc->getElementsByTagName('body')->item(0) instanceof DOMElement
                ? $doc->getElementsByTagName('body')->item(0)
                : null;
        }

        usort($candidates, function ($a, $b) {
            return $b['score'] <=> $a['score'];
        });

        return $candidates[0]['element'];
    }

    /**
     * For old-style table-based layouts, find the highest-scoring <td>.
     *
     * @param DOMDocument $doc
     * @return DOMElement|null
     */
    private static function findTableBasedContent(DOMDocument $doc): ?DOMElement
    {
        $tables = $doc->getElementsByTagName('table');
        $hasTableLayout = false;

        foreach ($tables as $table) {
            if (!($table instanceof DOMElement)) {
                continue;
            }
            $width = (int) $table->getAttribute('width');
            $class = strtolower($table->getAttribute('class') ?? '');
            if ($width > 400
                || strpos($class, 'content') !== false
                || strpos($class, 'article') !== false
                || $table->getAttribute('align') === 'center') {
                $hasTableLayout = true;
                break;
            }
        }

        if (!$hasTableLayout) {
            return null;
        }

        $cells = [];
        $tds = $doc->getElementsByTagName('td');
        foreach ($tds as $td) {
            if ($td instanceof DOMElement) {
                $cells[] = $td;
            }
        }

        return ContentScorer::findBestElement($cells);
    }

    /**
     * Check if $parent contains $child as a descendant.
     *
     * @param DOMElement $parent
     * @param DOMElement $child
     * @return bool
     */
    private static function domContains(DOMElement $parent, DOMElement $child): bool
    {
        $node = $child;
        while ($node !== null) {
            if ($node === $parent) {
                return true;
            }
            $node = $node->parentNode instanceof DOMElement ? $node->parentNode : null;
        }
        return false;
    }
}
