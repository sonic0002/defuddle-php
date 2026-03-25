<?php

declare(strict_types=1);

namespace Defuddle;

class DefuddleOptions
{
    /** @var bool Remove elements matching exact CSS selectors (nav, footer, ads, etc.) */
    public $removeExactSelectors = true;

    /** @var bool Remove elements whose class/id matches partial patterns */
    public $removePartialSelectors = true;

    /** @var bool Remove elements hidden via display:none, aria-hidden, etc. */
    public $removeHidden = true;

    /** @var bool Remove images below MIN_IMAGE_DIMENSION */
    public $removeSmallImages = true;

    /** @var bool Use heuristic content scoring to remove low-value blocks */
    public $scoreContent = true;

    /** @var bool Remove content-pattern elements (breadcrumbs, bylines, boilerplate) */
    public $removeContentPatterns = true;

    /** @var bool Standardize HTML (normalize spaces, strip comments, fix headings) */
    public $standardize = true;

    /** @var bool Output debug info in the result */
    public $debug = false;

    /** @var string|null Base URL for resolving relative links */
    public $url = null;

    /** @var string|null Override the content root selector */
    public $contentSelector = null;
}
