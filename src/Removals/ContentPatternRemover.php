<?php

declare(strict_types=1);

namespace Defuddle\Removals;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Defuddle\Content\ContentScorer;

class ContentPatternRemover
{
    private const DATE_PATTERN = '/\b(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\.?\s+\d{1,2}/i';
    private const READ_TIME_PATTERN = '/\d+\s*min(?:ute)?s?\s+read\b/i';
    private const STARTS_WITH_BY = '/^by\s+\S/i';

    private const BOILERPLATE_PATTERNS = [
        '/^This (?:article|story|piece) (?:appeared|was published|originally appeared) in\b/i',
        '/^A version of this (?:article|story) (?:appeared|was published) in\b/i',
        '/^Originally (?:published|appeared) (?:in|on|at)\b/i',
        '/^Any re-?use permitted\b/i',
    ];

    /**
     * Remove content patterns from the already-isolated content element.
     *
     * @param DOMElement $root  The content root element
     * @param bool       $debug
     * @param string     $url
     * @return array
     */
    public static function remove(DOMElement $root, bool $debug = false, string $url = ''): array
    {
        $removed = [];

        self::removeHeroHeader($root, $debug, $removed);
        self::removeBreadcrumbs($root, $debug, $removed);
        self::removeAuthorBylines($root, $debug, $removed);
        self::removeReadTimeBlocks($root, $debug, $removed);
        self::removeBoilerplateSentences($root, $debug, $removed);
        self::removeTrailingThinSections($root, $debug, $removed);

        return $removed;
    }

    /**
     * Remove hero header blocks: heading + <time> near the start with minimal prose.
     */
    private static function removeHeroHeader(DOMElement $root, bool $debug, array &$removed): void
    {
        $xpath = new DOMXPath($root->ownerDocument);
        $timeNodes = iterator_to_array($xpath->query('.//time', $root) ?: []);

        foreach ($timeNodes as $time) {
            if (!($time instanceof DOMElement)) {
                continue;
            }

            // Only act near the top of content
            $textBefore = self::getTextBefore($root, $time);
            if (strlen($textBefore) > 400) {
                continue;
            }

            // Walk up to find a container with a heading and minimal prose
            $container = $time->parentNode;
            $depth = 0;
            while ($container instanceof DOMElement && $container !== $root && $depth < 4) {
                $headings = 0;
                foreach (['h1', 'h2', 'h3'] as $tag) {
                    $headings += $container->getElementsByTagName($tag)->length;
                }

                if ($headings > 0) {
                    $proseWords = self::countProseWords($container);
                    if ($proseWords < 30) {
                        self::safeRemove($container, $root, $debug, $removed, 'removeHeroHeader');
                        break;
                    }
                }

                $container = $container->parentNode;
                $depth++;
            }
        }
    }

    /**
     * Remove breadcrumb-style navigation lists.
     */
    private static function removeBreadcrumbs(DOMElement $root, bool $debug, array &$removed): void
    {
        $xpath = new DOMXPath($root->ownerDocument);

        foreach (['ul', 'ol', 'nav'] as $tag) {
            $lists = iterator_to_array($xpath->query('.//' . $tag, $root) ?: []);

            foreach ($lists as $list) {
                if (!($list instanceof DOMElement)) {
                    continue;
                }

                // Only act near top
                $textBefore = self::getTextBefore($root, $list);
                if (strlen($textBefore) > 600) {
                    continue;
                }

                if (self::isBreadcrumbList($list)) {
                    self::safeRemove($list, $root, $debug, $removed, 'removeBreadcrumbs');
                }
            }
        }

        // Also check aria-label="breadcrumb" elements
        $breadcrumbs = iterator_to_array(
            $xpath->query('.//*[contains(@aria-label, "breadcrumb") or contains(@class, "breadcrumb")]', $root) ?: []
        );
        foreach ($breadcrumbs as $bc) {
            if (!($bc instanceof DOMElement)) {
                continue;
            }
            self::safeRemove($bc, $root, $debug, $removed, 'removeBreadcrumbs');
        }
    }

    /**
     * Check if a list looks like a breadcrumb (short all-link items with shallow paths).
     */
    private static function isBreadcrumbList(DOMElement $list): bool
    {
        $items = $list->childNodes;
        $linkOnlyItems = 0;
        $totalItems = 0;

        foreach ($items as $item) {
            if (!($item instanceof DOMElement)) {
                continue;
            }
            $tag = strtolower($item->tagName);
            if ($tag !== 'li' && $tag !== 'a') {
                continue;
            }
            $totalItems++;
            $text = trim($item->textContent ?? '');
            $words = ContentScorer::countWords($text);

            if ($words <= 4) {
                $links = $item->getElementsByTagName('a');
                if ($links->length > 0 || strtolower($item->tagName) === 'a') {
                    $linkOnlyItems++;
                }
            }
        }

        if ($totalItems < 2 || $totalItems > 8) {
            return false;
        }

        // Allow last item to be plain text (current page), so threshold is 0.5
        return $linkOnlyItems >= $totalItems * 0.5;
    }

    /**
     * Remove short author bylines near the start of content.
     */
    private static function removeAuthorBylines(DOMElement $root, bool $debug, array &$removed): void
    {
        $xpath = new DOMXPath($root->ownerDocument);

        // Check direct children and shallow descendants
        $candidates = iterator_to_array($xpath->query('.//*[not(ancestor::p)]', $root) ?: []);

        foreach ($candidates as $el) {
            if (!($el instanceof DOMElement)) {
                continue;
            }

            $textBefore = self::getTextBefore($root, $el);
            if (strlen($textBefore) > 600) {
                continue;
            }

            $text = trim($el->textContent ?? '');
            $words = ContentScorer::countWords($text);

            if ($words < 2 || $words > 15) {
                continue;
            }

            if (preg_match(self::STARTS_WITH_BY, $text)) {
                self::safeRemove($el, $root, $debug, $removed, 'removeAuthorBylines');
            }
        }
    }

    /**
     * Remove read-time metadata blocks near the start.
     */
    private static function removeReadTimeBlocks(DOMElement $root, bool $debug, array &$removed): void
    {
        $xpath = new DOMXPath($root->ownerDocument);

        // Leaf elements near top
        $candidates = iterator_to_array($xpath->query('.//*[not(*)]', $root) ?: []);

        foreach ($candidates as $el) {
            if (!($el instanceof DOMElement)) {
                continue;
            }

            $textBefore = self::getTextBefore($root, $el);
            if (strlen($textBefore) > 400) {
                continue;
            }

            $text = trim($el->textContent ?? '');
            $words = ContentScorer::countWords($text);

            if ($words > 10) {
                continue;
            }

            if (preg_match(self::READ_TIME_PATTERN, $text)) {
                self::safeRemove($el, $root, $debug, $removed, 'removeReadTimeBlocks');
            } elseif (preg_match(self::DATE_PATTERN, $text) && preg_match(self::READ_TIME_PATTERN, $text)) {
                self::safeRemove($el, $root, $debug, $removed, 'removeReadTimeBlocks');
            }
        }
    }

    /**
     * Remove boilerplate sentences ("This article appeared in...", etc.)
     */
    private static function removeBoilerplateSentences(DOMElement $root, bool $debug, array &$removed): void
    {
        $xpath = new DOMXPath($root->ownerDocument);

        // Check <p> elements near the end
        $pElements = iterator_to_array($xpath->query('.//p', $root) ?: []);

        foreach ($pElements as $p) {
            if (!($p instanceof DOMElement)) {
                continue;
            }

            $text = trim($p->textContent ?? '');
            foreach (self::BOILERPLATE_PATTERNS as $pattern) {
                if (preg_match($pattern, $text)) {
                    self::safeRemove($p, $root, $debug, $removed, 'removeBoilerplateSentences');
                    break;
                }
            }
        }
    }

    /**
     * Remove trailing thin sections that are < 15% of total content word count.
     */
    private static function removeTrailingThinSections(DOMElement $root, bool $debug, array &$removed): void
    {
        $totalWords = ContentScorer::countWords($root->textContent ?? '');
        if ($totalWords < 100) {
            return;
        }

        $threshold = $totalWords * 0.15;
        $children = [];

        foreach ($root->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $children[] = $child;
            }
        }

        // Check last few children
        $lastChildren = array_slice($children, -3);
        foreach (array_reverse($lastChildren) as $child) {
            $tag = strtolower($child->tagName);
            if (!in_array($tag, ['div', 'section', 'aside'], true)) {
                continue;
            }

            $words = ContentScorer::countWords($child->textContent ?? '');
            if ($words < $threshold) {
                $headings = 0;
                foreach (['h2', 'h3', 'h4'] as $htag) {
                    $headings += $child->getElementsByTagName($htag)->length;
                }
                if ($headings > 0) {
                    self::safeRemove($child, $root, $debug, $removed, 'removeTrailingThinSections');
                }
            }
        }
    }

    /**
     * Safely remove a node, ensuring it's not the root and its parent exists.
     */
    private static function safeRemove(
        DOMElement $node,
        DOMElement $root,
        bool $debug,
        array &$removed,
        string $step
    ): void {
        if ($node === $root) {
            return;
        }
        if (!$node->parentNode) {
            return;
        }

        if ($debug) {
            $removed[] = [
                'step' => $step,
                'tag' => $node->tagName,
                'text' => substr(trim($node->textContent ?? ''), 0, 80),
            ];
        }

        $node->parentNode->removeChild($node);
    }

    /**
     * Get the approximate text content before a given element in the root.
     * Used to determine proximity to start of content.
     */
    private static function getTextBefore(DOMElement $root, DOMElement $target): string
    {
        $rootText = $root->textContent ?? '';
        $targetText = $target->textContent ?? '';

        $pos = strpos($rootText, substr(trim($targetText), 0, 30));
        if ($pos === false) {
            return '';
        }

        return substr($rootText, 0, $pos);
    }

    /**
     * Count words in prose (p, li elements) — excludes heading text.
     */
    private static function countProseWords(DOMElement $el): int
    {
        $text = '';
        foreach (['p', 'li', 'dd'] as $tag) {
            $nodes = $el->getElementsByTagName($tag);
            foreach ($nodes as $node) {
                $text .= ' ' . ($node->textContent ?? '');
            }
        }
        return ContentScorer::countWords($text);
    }
}
