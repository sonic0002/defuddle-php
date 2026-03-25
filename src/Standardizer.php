<?php

declare(strict_types=1);

namespace Defuddle;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMXPath;
use Defuddle\Constants\Elements;

class Standardizer
{
    /**
     * Standardize HTML in a content element:
     * - Remove HTML comments
     * - Normalize non-breaking spaces to regular spaces
     * - Convert <h1> to <h2> (avoid title duplication)
     * - Strip disallowed attributes
     * - Remove empty elements
     *
     * @param DOMElement $root
     * @param bool       $debug
     */
    public static function standardize(DOMElement $root, bool $debug = false): void
    {
        self::removeComments($root);
        self::normalizeNbsp($root);
        self::convertH1ToH2($root);
        self::stripAttributes($root);
        self::removeEmptyElements($root);
    }

    /**
     * Remove all HTML comment nodes from a subtree.
     */
    private static function removeComments(DOMElement $root): void
    {
        $xpath = new DOMXPath($root->ownerDocument);
        $comments = iterator_to_array($xpath->query('.//comment()', $root) ?: []);
        foreach ($comments as $comment) {
            if ($comment->parentNode) {
                $comment->parentNode->removeChild($comment);
            }
        }
    }

    /**
     * Replace non-breaking spaces (\xc2\xa0 in UTF-8) with regular spaces in text nodes.
     */
    private static function normalizeNbsp(DOMElement $root): void
    {
        $xpath = new DOMXPath($root->ownerDocument);
        $textNodes = iterator_to_array($xpath->query('.//text()', $root) ?: []);
        foreach ($textNodes as $textNode) {
            $value = $textNode->nodeValue ?? '';
            if (strpos($value, "\xc2\xa0") !== false) {
                $textNode->nodeValue = str_replace("\xc2\xa0", ' ', $value);
            }
        }
    }

    /**
     * Convert <h1> elements to <h2> to avoid title duplication.
     */
    private static function convertH1ToH2(DOMElement $root): void
    {
        $doc = $root->ownerDocument;
        $h1s = iterator_to_array($root->getElementsByTagName('h1'));
        foreach ($h1s as $h1) {
            if (!($h1 instanceof DOMElement)) {
                continue;
            }
            $h2 = $doc->createElement('h2');
            // Copy attributes
            foreach (iterator_to_array($h1->attributes) as $attr) {
                $h2->setAttribute($attr->name, $attr->value);
            }
            // Move children
            while ($h1->firstChild) {
                $h2->appendChild($h1->firstChild);
            }
            $h1->parentNode->replaceChild($h2, $h1);
        }
    }

    /**
     * Strip attributes not in the allowed list.
     * Always preserves id attributes on elements that look like footnote anchors.
     */
    private static function stripAttributes(DOMElement $root): void
    {
        $allowed = array_flip(Elements::ALLOWED_ATTRIBUTES);
        $xpath = new DOMXPath($root->ownerDocument);
        $allElements = iterator_to_array($xpath->query('.//*', $root) ?: []);

        foreach ($allElements as $el) {
            if (!($el instanceof DOMElement)) {
                continue;
            }

            $toRemove = [];
            foreach (iterator_to_array($el->attributes) as $attr) {
                $name = strtolower($attr->name);

                // Always allow aria-* attributes
                if (strpos($name, 'aria-') === 0) {
                    continue;
                }

                // Allow data-* only for specific keys
                if (strpos($name, 'data-') === 0 && !isset($allowed[$name])) {
                    $toRemove[] = $attr->name;
                    continue;
                }

                if (!isset($allowed[$name])) {
                    // Keep id on footnote-related elements
                    if ($name === 'id') {
                        $id = strtolower($attr->value ?? '');
                        if (strpos($id, 'fn') === 0 || strpos($id, 'ref') === 0 || strpos($id, 'footnote') === 0) {
                            continue;
                        }
                    }
                    $toRemove[] = $attr->name;
                }
            }

            foreach ($toRemove as $attrName) {
                $el->removeAttribute($attrName);
            }
        }
    }

    /**
     * Remove empty block elements (no text, no meaningful children).
     */
    private static function removeEmptyElements(DOMElement $root): void
    {
        $allowedEmpty = array_flip(Elements::ALLOWED_EMPTY_ELEMENTS);
        $emptyTags = ['p', 'div', 'span', 'section', 'aside', 'li'];
        $changed = true;

        // Multiple passes to handle nested empty elements
        while ($changed) {
            $changed = false;
            foreach ($emptyTags as $tag) {
                $elements = iterator_to_array($root->getElementsByTagName($tag));
                foreach ($elements as $el) {
                    if (!($el instanceof DOMElement)) {
                        continue;
                    }
                    if ($el === $root) {
                        continue;
                    }
                    if (isset($allowedEmpty[strtolower($el->tagName)])) {
                        continue;
                    }
                    if (self::isEffectivelyEmpty($el)) {
                        if ($el->parentNode) {
                            $el->parentNode->removeChild($el);
                            $changed = true;
                        }
                    }
                }
            }
        }
    }

    /**
     * Check if an element is effectively empty (no visible text, no media).
     *
     * @param DOMElement $el
     * @return bool
     */
    private static function isEffectivelyEmpty(DOMElement $el): bool
    {
        $text = trim($el->textContent ?? '');
        if ($text !== '') {
            return false;
        }

        // Contains media elements
        foreach (['img', 'video', 'audio', 'iframe', 'svg', 'picture', 'canvas'] as $mediaTag) {
            if ($el->getElementsByTagName($mediaTag)->length > 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get the inner HTML of an element as a string.
     *
     * @param DOMElement $el
     * @return string
     */
    public static function getInnerHtml(DOMElement $el): string
    {
        $doc = $el->ownerDocument;
        $html = '';
        foreach ($el->childNodes as $child) {
            $html .= $doc->saveHTML($child);
        }
        return $html;
    }
}
