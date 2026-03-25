<?php

declare(strict_types=1);

namespace Defuddle\Removals;

use DOMDocument;
use DOMElement;
use DOMXPath;

class HiddenRemover
{
    /**
     * Remove hidden elements from a document.
     * Detects: inline display:none/visibility:hidden/opacity:0,
     * [hidden] attribute, aria-hidden="true", and utility classes.
     *
     * @param DOMDocument $doc
     * @param bool $debug
     * @return array
     */
    public static function remove(DOMDocument $doc, bool $debug = false): array
    {
        $removed = [];
        $xpath = new DOMXPath($doc);

        $all = iterator_to_array($xpath->query('//*') ?: []);
        $toRemove = [];

        foreach ($all as $node) {
            if (!($node instanceof DOMElement)) {
                continue;
            }

            if (self::isHidden($node)) {
                // Preserve math content even if hidden (katex-mathml pattern)
                if (self::containsMath($node)) {
                    continue;
                }
                $toRemove[] = $node;
            }
        }

        foreach ($toRemove as $node) {
            if (!$node->parentNode) {
                continue;
            }
            if ($debug) {
                $removed[] = [
                    'step' => 'removeHidden',
                    'tag' => $node->tagName,
                    'class' => $node->getAttribute('class'),
                    'reason' => self::getHiddenReason($node),
                ];
            }
            $node->parentNode->removeChild($node);
        }

        return $removed;
    }

    /**
     * Determine if an element is hidden.
     *
     * @param DOMElement $node
     * @return bool
     */
    private static function isHidden(DOMElement $node): bool
    {
        // [hidden] attribute
        if ($node->hasAttribute('hidden')) {
            return true;
        }

        // aria-hidden="true"
        if ($node->getAttribute('aria-hidden') === 'true') {
            return true;
        }

        // Inline style: display:none, visibility:hidden, opacity:0
        $style = $node->getAttribute('style') ?? '';
        if ($style && self::styleHides($style)) {
            return true;
        }

        // CSS utility classes
        $class = $node->getAttribute('class') ?? '';
        if ($class && self::classHides($class)) {
            return true;
        }

        return false;
    }

    /**
     * Check if inline style hides the element.
     *
     * @param string $style
     * @return bool
     */
    private static function styleHides(string $style): bool
    {
        return (bool) preg_match(
            '/(?:^|;)\s*(?:display\s*:\s*none|visibility\s*:\s*hidden|opacity\s*:\s*0)\s*(?:;|$)/i',
            $style
        );
    }

    /**
     * Check if class tokens indicate hidden element.
     *
     * @param string $class
     * @return bool
     */
    private static function classHides(string $class): bool
    {
        $tokens = preg_split('/\s+/', trim($class)) ?: [];
        foreach ($tokens as $token) {
            if ($token === 'hidden' || $token === 'invisible') {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if element contains math content (preserve even if hidden).
     *
     * @param DOMElement $node
     * @return bool
     */
    private static function containsMath(DOMElement $node): bool
    {
        $class = strtolower($node->getAttribute('class') ?? '');
        if (strpos($class, 'katex-mathml') !== false || strpos($class, 'math') !== false) {
            return true;
        }

        $math = $node->getElementsByTagName('math');
        return $math->length > 0;
    }

    /**
     * Get the reason an element was considered hidden (for debug output).
     *
     * @param DOMElement $node
     * @return string
     */
    private static function getHiddenReason(DOMElement $node): string
    {
        if ($node->hasAttribute('hidden')) {
            return '[hidden] attribute';
        }
        if ($node->getAttribute('aria-hidden') === 'true') {
            return 'aria-hidden="true"';
        }
        $style = $node->getAttribute('style') ?? '';
        if ($style && self::styleHides($style)) {
            return 'inline style';
        }
        return 'CSS class';
    }
}
