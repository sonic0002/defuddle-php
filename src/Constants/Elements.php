<?php

declare(strict_types=1);

namespace Defuddle\Constants;

class Elements
{
    /**
     * Entry point selectors tried in priority order when finding main content.
     * Earlier entries have higher base score weight.
     */
    public const ENTRY_POINT_SELECTORS = [
        '#post',
        '.post-content',
        '.post-body',
        '.article-content',
        '#article-content',
        '.article_post',
        '.article-wrapper',
        '.entry-content',
        '.content-article',
        '.instapaper_body',
        '.post',
        '.markdown-body',
        'article',
        '[role="article"]',
        'main',
        '[role="main"]',
        '#content',
        'body',
    ];

    /**
     * Block-level elements used for fallback content scoring.
     */
    public const BLOCK_ELEMENTS = [
        'div', 'section', 'article', 'main', 'aside',
        'header', 'footer', 'nav', 'content',
    ];

    public const BLOCK_ELEMENTS_SELECTOR = 'div,section,article,main,aside,header,footer,nav';

    /**
     * Class/id tokens that positively indicate genuine content.
     */
    public const CONTENT_INDICATORS = [
        'article', 'body', 'content', 'entry', 'hentry', 'main',
        'page', 'post', 'text', 'blog', 'story',
    ];

    /**
     * Class/id tokens that negatively indicate navigation/non-content.
     */
    public const NAV_INDICATORS = [
        'nav', 'navigation', 'menu', 'sidebar', 'header', 'footer',
        'breadcrumb', 'pagination', 'pager', 'tags', 'categories',
    ];

    /**
     * Social media profile URL patterns used in link density detection.
     */
    public const SOCIAL_MEDIA_PATTERNS = [
        'twitter.com/', 'facebook.com/', 'instagram.com/', 'linkedin.com/',
        'youtube.com/', 'tiktok.com/', 'pinterest.com/', 'reddit.com/',
    ];

    /**
     * Minimum image dimension (px) to keep. Smaller images are decorative.
     */
    public const MIN_IMAGE_DIMENSION = 33;

    /**
     * Footnote list selectors — protected from removal.
     */
    public const FOOTNOTE_LIST_SELECTORS = [
        'div.footnote ol',
        'div.footnotes ol',
        'div[role="doc-endnotes"]',
        'div[role="doc-footnotes"]',
        'ol.footnotes-list',
        'ol.footnotes',
        'ol.references',
        'section.footnotes ol',
        'section[role="doc-endnotes"]',
        'section[role="doc-footnotes"]',
        'section[role="doc-bibliography"]',
        'ul.footnotes-list',
        'ul.ltx_biblist',
        '#footnotes',
    ];

    /**
     * Attributes allowed in standardized output HTML.
     */
    public const ALLOWED_ATTRIBUTES = [
        'alt', 'allow', 'allowfullscreen', 'aria-label', 'checked',
        'colspan', 'controls', 'data-latex', 'data-src', 'data-srcset',
        'data-callout', 'data-callout-title', 'data-lang', 'dir',
        'frameborder', 'headers', 'height', 'href', 'kind', 'label',
        'lang', 'role', 'rowspan', 'src', 'srclang', 'srcset',
        'title', 'type', 'width', 'datetime',
    ];

    /**
     * Elements allowed to be empty (void/media elements).
     */
    public const ALLOWED_EMPTY_ELEMENTS = [
        'area', 'audio', 'br', 'col', 'embed', 'figure', 'hr',
        'iframe', 'img', 'input', 'link', 'meta', 'picture',
        'source', 'svg', 'td', 'th', 'track', 'video', 'wbr',
    ];
}
