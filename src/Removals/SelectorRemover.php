<?php

declare(strict_types=1);

namespace Defuddle\Removals;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Symfony\Component\CssSelector\CssSelectorConverter;
use Defuddle\Constants\Selectors;
use Defuddle\Constants\Elements;

class SelectorRemover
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
     * Remove elements matching exact CSS selectors.
     *
     * @param DOMDocument  $doc
     * @param DOMElement|null $mainContent  Protect this element and its ancestors
     * @param bool         $debug
     * @return array
     */
    public static function removeExact(DOMDocument $doc, ?DOMElement $mainContent = null, bool $debug = false): array
    {
        $removed = [];
        $xpath = new DOMXPath($doc);
        $converter = self::getConverter();

        $toRemove = [];

        foreach (Selectors::EXACT_SELECTORS as $selector) {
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
                    if ($mainContent && self::isAncestorOrSelf($node, $mainContent)) {
                        continue;
                    }
                    if (self::isInsideCodeBlock($node)) {
                        continue;
                    }
                    $toRemove[$selector][] = $node;
                }
            } catch (\Exception $e) {
                // Skip unsupported selectors silently
            }
        }

        // Special handling: scripts (not math scripts)
        try {
            $scripts = iterator_to_array($xpath->query('//script') ?: []);
            foreach ($scripts as $node) {
                if (!($node instanceof DOMElement)) {
                    continue;
                }
                $type = strtolower($node->getAttribute('type') ?? '');
                if (strpos($type, 'math/') === 0) {
                    continue;
                }
                $toRemove['script'][] = $node;
            }
        } catch (\Exception $e) {
        }

        // Special handling: iframes — keep video embeds, remove others
        try {
            $iframes = iterator_to_array($xpath->query('//iframe') ?: []);
            foreach ($iframes as $node) {
                if (!($node instanceof DOMElement)) {
                    continue;
                }
                $src = strtolower($node->getAttribute('src') ?? '');
                if (self::isVideoEmbed($src)) {
                    continue;
                }
                if ($mainContent && self::isAncestorOrSelf($node, $mainContent)) {
                    continue;
                }
                $toRemove['iframe'][] = $node;
            }
        } catch (\Exception $e) {
        }

        // Special handling: .ad class — keep elements with "gradient" in class name
        try {
            $adNodes = iterator_to_array(
                $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " ad ")]') ?: []
            );
            foreach ($adNodes as $node) {
                if (!($node instanceof DOMElement)) {
                    continue;
                }
                $class = $node->getAttribute('class') ?? '';
                if (strpos($class, 'gradient') !== false) {
                    continue;
                }
                if ($mainContent && self::isAncestorOrSelf($node, $mainContent)) {
                    continue;
                }
                $toRemove['.ad'][] = $node;
            }
        } catch (\Exception $e) {
        }

        // Also handle aside:not([class*="callout"])
        try {
            $asides = iterator_to_array($xpath->query('//aside') ?: []);
            foreach ($asides as $node) {
                if (!($node instanceof DOMElement)) {
                    continue;
                }
                $class = $node->getAttribute('class') ?? '';
                if (strpos(strtolower($class), 'callout') !== false) {
                    continue;
                }
                if ($mainContent && self::isAncestorOrSelf($node, $mainContent)) {
                    continue;
                }
                $toRemove['aside'][] = $node;
            }
        } catch (\Exception $e) {
        }

        // Batch remove
        foreach ($toRemove as $selectorKey => $nodes) {
            foreach ($nodes as $node) {
                if (!$node->parentNode) {
                    continue;
                }
                if (self::isFootnoteContainer($node)) {
                    continue;
                }
                if ($debug) {
                    $removed[] = [
                        'step' => 'removeExact',
                        'selector' => $selectorKey,
                        'tag' => $node->tagName,
                        'class' => $node->getAttribute('class'),
                    ];
                }
                $node->parentNode->removeChild($node);
            }
        }

        return $removed;
    }

    /**
     * Remove elements whose class/id attributes match partial selector patterns.
     *
     * @param DOMDocument  $doc
     * @param DOMElement|null $mainContent
     * @param bool         $debug
     * @return array
     */
    public static function removePartial(DOMDocument $doc, ?DOMElement $mainContent = null, bool $debug = false): array
    {
        $removed = [];
        $xpath = new DOMXPath($doc);
        $regex = Selectors::getPartialRegex();

        // Build XPath to get elements with any of the tested attributes
        $attrConditions = array_map(function ($attr) {
            return '@' . $attr;
        }, Selectors::PARTIAL_MATCH_ATTRIBUTES);
        $xpathExpr = '//*[' . implode(' or ', $attrConditions) . ']';

        $nodes = iterator_to_array($xpath->query($xpathExpr) ?: []);
        $toRemove = [];

        foreach ($nodes as $node) {
            if (!($node instanceof DOMElement)) {
                continue;
            }

            // Skip code elements
            $tag = strtolower($node->tagName);
            if ($tag === 'code' || $tag === 'pre') {
                continue;
            }
            if (self::isInsideCodeBlock($node)) {
                continue;
            }

            // Combine all relevant attribute values
            $combined = '';
            foreach (Selectors::PARTIAL_MATCH_ATTRIBUTES as $attr) {
                $val = $node->getAttribute($attr);
                if ($val) {
                    $combined .= ' ' . $val;
                }
            }

            if (!preg_match($regex, $combined)) {
                continue;
            }

            if ($mainContent && self::isAncestorOrSelf($node, $mainContent)) {
                continue;
            }

            // Protect footnote containers
            if (self::isFootnoteContainer($node)) {
                continue;
            }

            $toRemove[] = $node;
        }

        foreach ($toRemove as $node) {
            if (!$node->parentNode) {
                continue;
            }
            if ($debug) {
                $removed[] = [
                    'step' => 'removePartial',
                    'tag' => $node->tagName,
                    'class' => $node->getAttribute('class'),
                    'id' => $node->getAttribute('id'),
                ];
            }
            $node->parentNode->removeChild($node);
        }

        return $removed;
    }

    /**
     * Check if a URL looks like a valid video embed.
     */
    private static function isVideoEmbed(string $src): bool
    {
        $videoPatterns = ['youtube.com', 'youtu.be', 'vimeo.com', 'twitter.com', 'x.com', 'datawrapper.de'];
        foreach ($videoPatterns as $pattern) {
            if (strpos($src, $pattern) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if $node is an ancestor of $target (or $target itself).
     */
    private static function isAncestorOrSelf(DOMElement $node, DOMElement $target): bool
    {
        $current = $target;
        while ($current !== null) {
            if ($current === $node) {
                return true;
            }
            $current = $current->parentNode instanceof DOMElement ? $current->parentNode : null;
        }
        return false;
    }

    /**
     * Check if element is inside a <code> or <pre> block.
     */
    private static function isInsideCodeBlock(DOMElement $node): bool
    {
        $parent = $node->parentNode;
        while ($parent instanceof DOMElement) {
            $tag = strtolower($parent->tagName);
            if ($tag === 'code' || $tag === 'pre') {
                return true;
            }
            $parent = $parent->parentNode instanceof DOMElement ? $parent->parentNode : null;
        }
        return false;
    }

    /**
     * Check if element is a footnote container that should be protected.
     */
    private static function isFootnoteContainer(DOMElement $node): bool
    {
        $converter = self::getConverter();
        foreach (Elements::FOOTNOTE_LIST_SELECTORS as $sel) {
            try {
                $xpathExpr = $converter->toXPath($sel);
                // Check if this node matches the selector
                $xpath = new DOMXPath($node->ownerDocument);
                $matches = $xpath->query($xpathExpr);
                if ($matches) {
                    foreach ($matches as $match) {
                        if ($match === $node) {
                            return true;
                        }
                    }
                }
            } catch (\Exception $e) {
            }
        }
        return false;
    }
}
