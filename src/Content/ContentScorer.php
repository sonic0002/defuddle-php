<?php

declare(strict_types=1);

namespace Defuddle\Content;

use DOMDocument;
use DOMElement;
use DOMNode;
use Defuddle\Constants\Elements;

class ContentScorer
{
    /**
     * Score an element as a potential content container.
     * Higher = more likely to be main content.
     *
     * @param DOMElement $el
     * @return float
     */
    public static function scoreElement(DOMElement $el): float
    {
        $text = $el->textContent ?? '';
        $words = self::countWords($text);

        $score = (float) $words;

        // Paragraphs are a strong positive signal
        $paragraphs = $el->getElementsByTagName('p');
        $score += $paragraphs->length * 10;

        // Commas suggest prose rather than lists/navigation
        $score += substr_count($text, ',');

        // Content-indicating class/id names
        $classId = strtolower(($el->getAttribute('class') ?? '') . ' ' . ($el->getAttribute('id') ?? ''));
        foreach (Elements::CONTENT_INDICATORS as $indicator) {
            if (strpos($classId, $indicator) !== false) {
                $score += 15;
                break;
            }
        }

        // Link density penalty
        $linkDensity = self::getLinkDensity($el);
        $score *= max(0.5, 1.0 - $linkDensity);

        return $score;
    }

    /**
     * Score an element as a potential non-content block (for removal).
     * Returns a score where < 0 means the element should be removed.
     *
     * @param DOMElement $el
     * @return float
     */
    public static function scoreNonContentBlock(DOMElement $el): float
    {
        $score = 0.0;

        $classId = strtolower(($el->getAttribute('class') ?? '') . ' ' . ($el->getAttribute('id') ?? ''));

        // Navigation indicators
        foreach (Elements::NAV_INDICATORS as $indicator) {
            if (strpos($classId, $indicator) !== false) {
                $score -= 10;
            }
        }

        // High link density
        $linkDensity = self::getLinkDensity($el);
        if ($linkDensity > 0.5) {
            $score -= 15;
        }

        // Social media profile links
        if (self::hasSocialMediaLinks($el)) {
            $score -= 15;
        }

        // Short author+date bylines
        if (self::isAuthorDateByline($el)) {
            $score -= 10;
        }

        // Card grid patterns (listing pages)
        if (self::isCardGrid($el)) {
            $score -= 15;
        }

        return $score;
    }

    /**
     * Score all block elements in the document and remove those scoring below 0.
     * Protects ancestors of mainContent from removal.
     *
     * @param DOMDocument $doc
     * @param DOMElement $mainContent
     * @param bool $debug
     * @return array List of removed element descriptions
     */
    public static function scoreAndRemove(DOMDocument $doc, DOMElement $mainContent, bool $debug = false): array
    {
        $removed = [];
        $body = $doc->getElementsByTagName('body')->item(0);
        if (!$body) {
            return $removed;
        }

        $selector = Elements::BLOCK_ELEMENTS_SELECTOR;
        $tags = explode(',', $selector);
        $candidates = [];
        foreach ($tags as $tag) {
            $elements = $doc->getElementsByTagName(trim($tag));
            foreach ($elements as $el) {
                $candidates[] = $el;
            }
        }

        // Collect elements to remove (don't remove while iterating)
        $toRemove = [];
        foreach ($candidates as $el) {
            if (!($el instanceof DOMElement)) {
                continue;
            }
            // Never remove an ancestor of mainContent
            if (self::isAncestorOf($el, $mainContent) || $el === $mainContent) {
                continue;
            }
            // Never remove an element that contains mainContent
            if (self::domContains($el, $mainContent)) {
                continue;
            }

            $score = self::scoreNonContentBlock($el);
            if ($score < 0) {
                $toRemove[] = $el;
                if ($debug) {
                    $removed[] = [
                        'step' => 'scoreAndRemove',
                        'score' => $score,
                        'tag' => $el->tagName,
                        'class' => $el->getAttribute('class'),
                    ];
                }
            }
        }

        foreach ($toRemove as $el) {
            if ($el->parentNode) {
                $el->parentNode->removeChild($el);
            }
        }

        return $removed;
    }

    /**
     * Find the highest-scoring element from a list.
     *
     * @param DOMElement[] $elements
     * @return DOMElement|null
     */
    public static function findBestElement(array $elements): ?DOMElement
    {
        $best = null;
        $bestScore = -INF;

        foreach ($elements as $el) {
            if (!($el instanceof DOMElement)) {
                continue;
            }
            $score = self::scoreElement($el);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $el;
            }
        }

        return $best;
    }

    /**
     * Calculate the link density of an element.
     * Link density = link text length / total text length.
     *
     * @param DOMElement $el
     * @return float 0.0 to 1.0
     */
    public static function getLinkDensity(DOMElement $el): float
    {
        $totalText = mb_strlen(trim($el->textContent ?? ''));
        if ($totalText === 0) {
            return 0.0;
        }

        $linkText = 0;
        $links = $el->getElementsByTagName('a');
        foreach ($links as $link) {
            $linkText += mb_strlen(trim($link->textContent ?? ''));
        }

        return min(1.0, $linkText / $totalText);
    }

    /**
     * Detect if an element looks like a card grid (listing page pattern).
     * 3+ headings, 2+ images, low prose per heading = card grid.
     *
     * @param DOMElement $el
     * @return bool
     */
    public static function isCardGrid(DOMElement $el): bool
    {
        $headings = 0;
        foreach (['h2', 'h3', 'h4'] as $tag) {
            $headings += $el->getElementsByTagName($tag)->length;
        }
        if ($headings < 3) {
            return false;
        }

        $images = $el->getElementsByTagName('img')->length;
        if ($images < 2) {
            return false;
        }

        $text = $el->textContent ?? '';
        $words = self::countWords($text);
        if ($words >= 500) {
            return false;
        }

        // Low prose per heading
        if ($headings > 0 && ($words / $headings) >= 20) {
            return false;
        }

        return true;
    }

    /**
     * Detect if an element is a short author+date byline (< 15 words).
     *
     * @param DOMElement $el
     * @return bool
     */
    public static function isAuthorDateByline(DOMElement $el): bool
    {
        $text = trim($el->textContent ?? '');
        $words = self::countWords($text);

        if ($words >= 15) {
            return false;
        }

        // Must contain both a date-like pattern and a name-like pattern
        $hasDate = (bool) preg_match(
            '/\b(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\.?\s+\d{1,2}|\d{4}|\b\d{1,2}\/\d{1,2}/i',
            $text
        );
        $hasByline = (bool) preg_match('/^by\s+/i', $text);

        return $hasDate || $hasByline;
    }

    /**
     * Check if an element contains social media profile links.
     *
     * @param DOMElement $el
     * @return bool
     */
    public static function hasSocialMediaLinks(DOMElement $el): bool
    {
        $links = $el->getElementsByTagName('a');
        $socialCount = 0;
        $totalLinks = $links->length;

        if ($totalLinks === 0) {
            return false;
        }

        foreach ($links as $link) {
            $href = strtolower($link->getAttribute('href') ?? '');
            foreach (Elements::SOCIAL_MEDIA_PATTERNS as $pattern) {
                if (strpos($href, $pattern) !== false) {
                    $socialCount++;
                    break;
                }
            }
        }

        return $socialCount > 0 && ($socialCount / $totalLinks) > 0.5;
    }

    /**
     * Count words in a string, CJK-aware.
     * CJK characters are counted individually as words.
     *
     * @param string $text
     * @return int
     */
    public static function countWords(string $text): int
    {
        if (trim($text) === '') {
            return 0;
        }

        // Count CJK characters individually
        $cjkCount = preg_match_all(
            '/[\x{3040}-\x{309F}\x{30A0}-\x{30FF}\x{AC00}-\x{D7FF}\x{4E00}-\x{9FFF}]/u',
            $text,
            $matches
        );
        $cjkCount = $cjkCount ?: 0;

        // Remove CJK characters and count remaining words
        $nonCjk = preg_replace(
            '/[\x{3040}-\x{309F}\x{30A0}-\x{30FF}\x{AC00}-\x{D7FF}\x{4E00}-\x{9FFF}]/u',
            ' ',
            $text
        );
        $parts = preg_split('/\s+/', trim($nonCjk ?? ''));
        $nonCjkWords = count(array_filter($parts ?? [], function ($p) {
            return $p !== '';
        }));

        return $cjkCount + $nonCjkWords;
    }

    /**
     * Check if $ancestor is an ancestor of (or equal to) $descendant.
     *
     * @param DOMElement $ancestor
     * @param DOMElement $descendant
     * @return bool
     */
    private static function isAncestorOf(DOMElement $ancestor, DOMElement $descendant): bool
    {
        $node = $descendant->parentNode;
        while ($node !== null) {
            if ($node === $ancestor) {
                return true;
            }
            $node = $node->parentNode;
        }
        return false;
    }

    /**
     * Check if $el contains $target as a descendant.
     *
     * @param DOMElement $el
     * @param DOMElement $target
     * @return bool
     */
    private static function domContains(DOMElement $el, DOMElement $target): bool
    {
        $node = $target;
        while ($node !== null) {
            if ($node === $el) {
                return true;
            }
            $node = $node->parentNode;
        }
        return false;
    }
}
