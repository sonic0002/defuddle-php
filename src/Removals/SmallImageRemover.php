<?php

declare(strict_types=1);

namespace Defuddle\Removals;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Defuddle\Constants\Elements;

class SmallImageRemover
{
    /**
     * Remove images smaller than MIN_IMAGE_DIMENSION in either dimension.
     * Only removes images where a dimension is explicitly specified.
     *
     * @param DOMDocument $doc
     * @param bool $debug
     * @return int Number of images removed
     */
    public static function remove(DOMDocument $doc, bool $debug = false): int
    {
        $xpath = new DOMXPath($doc);
        $count = 0;
        $min = Elements::MIN_IMAGE_DIMENSION;

        $toRemove = [];

        $images = iterator_to_array($xpath->query('//img | //svg') ?: []);
        foreach ($images as $img) {
            if (!($img instanceof DOMElement)) {
                continue;
            }

            [$width, $height] = self::getDimensions($img);

            // If either known dimension is below threshold, remove
            if (($width !== null && $width < $min) || ($height !== null && $height < $min)) {
                $toRemove[] = $img;
            }
        }

        foreach ($toRemove as $img) {
            if ($img->parentNode) {
                $img->parentNode->removeChild($img);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Extract width and height from a DOM element.
     * Checks HTML attributes first, then inline style.
     *
     * @param DOMElement $el
     * @return array [int|null $width, int|null $height]
     */
    private static function getDimensions(DOMElement $el): array
    {
        $width = null;
        $height = null;

        // HTML attributes
        $wAttr = $el->getAttribute('width');
        $hAttr = $el->getAttribute('height');

        if ($wAttr !== '' && is_numeric($wAttr)) {
            $width = (int) $wAttr;
        }
        if ($hAttr !== '' && is_numeric($hAttr)) {
            $height = (int) $hAttr;
        }

        // Inline style (override attributes)
        $style = $el->getAttribute('style') ?? '';
        if ($style) {
            if (preg_match('/\bwidth\s*:\s*(\d+)px/i', $style, $m)) {
                $width = (int) $m[1];
            }
            if (preg_match('/\bheight\s*:\s*(\d+)px/i', $style, $m)) {
                $height = (int) $m[1];
            }
        }

        return [$width, $height];
    }
}
