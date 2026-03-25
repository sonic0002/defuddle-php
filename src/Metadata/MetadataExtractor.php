<?php

declare(strict_types=1);

namespace Defuddle\Metadata;

use DOMDocument;
use DOMElement;
use DOMXPath;

class MetadataExtractor
{
    /** @var DOMDocument */
    private $doc;

    /** @var string|null */
    private $url;

    /** @var array|null */
    private $schemaOrgData;

    /** @var array */
    private $metaTags;

    /** @var DOMXPath */
    private $xpath;

    public function __construct(DOMDocument $doc, ?string $url, ?array $schemaOrgData, array $metaTags)
    {
        $this->doc = $doc;
        $this->url = $url;
        $this->schemaOrgData = $schemaOrgData;
        $this->metaTags = $metaTags;
        $this->xpath = new DOMXPath($doc);
    }

    /**
     * Extract all metadata fields from the document.
     *
     * @return array
     */
    public function extract(): array
    {
        $site = $this->extractSiteName();
        $title = $this->extractTitle($site);

        return [
            'title'       => $title,
            'description' => $this->extractDescription(),
            'author'      => $this->extractAuthor(),
            'published'   => $this->extractPublished(),
            'site'        => $site,
            'domain'      => $this->extractDomain(),
            'favicon'     => $this->extractFavicon(),
            'image'       => $this->extractImage(),
            'language'    => $this->extractLanguage(),
        ];
    }

    // ─── Title ───────────────────────────────────────────────────────────────

    private function extractTitle(string $siteName): string
    {
        $title = $this->getMeta('og:title', 'property')
            ?? $this->getMeta('twitter:title', 'name')
            ?? $this->getSchemaValue(['Article', 'NewsArticle', 'BlogPosting', 'WebPage'], 'headline')
            ?? $this->getMeta('title', 'name')
            ?? $this->getTitleElement()
            ?? '';

        return $this->cleanTitle($title, $siteName);
    }

    private function getTitleElement(): ?string
    {
        $nodes = $this->xpath->query('//title');
        if ($nodes && $nodes->length > 0) {
            return trim($nodes->item(0)->textContent ?? '');
        }
        return null;
    }

    /**
     * Strip site name from title using separator characters.
     */
    private function cleanTitle(string $title, string $siteName): string
    {
        if (!$title || !$siteName) {
            return $title;
        }

        // Separators: |, /, ·, –, —, -, :
        $separators = ['|', ' / ', ' · ', ' – ', ' — ', ' - ', ': '];

        foreach ($separators as $sep) {
            if (strpos($title, $sep) === false) {
                continue;
            }

            $parts = explode($sep, $title, 2);
            if (count($parts) !== 2) {
                continue;
            }

            $left = trim($parts[0]);
            $right = trim($parts[1]);

            // Check if either side matches the site name (fuzzy)
            if ($this->fuzzyMatch($right, $siteName)) {
                return $left;
            }
            if ($this->fuzzyMatch($left, $siteName)) {
                return $right;
            }
        }

        return $title;
    }

    /**
     * Fuzzy match: is $candidate similar to $target?
     * Strips punctuation and compares lowercase.
     */
    private function fuzzyMatch(string $candidate, string $target): bool
    {
        $normalize = function (string $s): string {
            return strtolower(preg_replace('/[^a-z0-9]/i', '', $s) ?? '');
        };

        $a = $normalize($candidate);
        $b = $normalize($target);

        if ($a === $b) {
            return true;
        }

        // One contains the other (for abbreviated site names)
        if (strlen($b) > 2 && (strpos($a, $b) !== false || strpos($b, $a) !== false)) {
            return true;
        }

        return false;
    }

    // ─── Description ─────────────────────────────────────────────────────────

    private function extractDescription(): string
    {
        return $this->getMeta('og:description', 'property')
            ?? $this->getMeta('twitter:description', 'name')
            ?? $this->getMeta('description', 'name')
            ?? $this->getSchemaValue(['Article', 'NewsArticle', 'BlogPosting', 'WebPage'], 'description')
            ?? '';
    }

    // ─── Author ───────────────────────────────────────────────────────────────

    private function extractAuthor(): string
    {
        // Meta tags (multiple names checked)
        foreach (['author', 'sailthru.author', 'citation_author', 'dc.creator', 'byl'] as $name) {
            $val = $this->getMeta($name, 'name');
            if ($val) {
                return $val;
            }
        }

        // Schema.org author
        $schemaAuthor = $this->getSchemaAuthor();
        if ($schemaAuthor) {
            return $schemaAuthor;
        }

        // DOM selectors
        $authorSelectors = [
            '//*[@class and contains(@class,"author") and not(contains(@class,"author-bio")) and not(ancestor::nav)]',
            '//*[@rel="author"]',
            '//*[@class and contains(@class,"byline") and not(ancestor::nav)]',
            '//*[@itemprop="author"]',
        ];

        foreach ($authorSelectors as $sel) {
            $nodes = $this->xpath->query($sel);
            if ($nodes && $nodes->length > 0) {
                // Prefer short elements (likely just a name, not a bio block)
                foreach ($nodes as $node) {
                    $text = trim($node->textContent ?? '');
                    $wordCount = count(array_filter(preg_split('/\s+/', $text) ?: []));
                    if ($text && $wordCount <= 6) {
                        return $this->stripByPrefix($text);
                    }
                }
            }
        }

        // "By X" near h1
        return $this->extractBylineNearHeading();
    }

    private function getSchemaAuthor(): string
    {
        if (!$this->schemaOrgData) {
            return '';
        }

        foreach ($this->schemaOrgData as $item) {
            if (!is_array($item)) {
                continue;
            }

            $author = $item['author'] ?? null;
            if (!$author) {
                continue;
            }

            if (is_string($author)) {
                return $author;
            }

            if (is_array($author)) {
                // Could be a Person object or array of them
                if (isset($author['name'])) {
                    return (string) $author['name'];
                }
                if (isset($author[0]['name'])) {
                    return (string) $author[0]['name'];
                }
            }
        }

        return '';
    }

    private function extractBylineNearHeading(): string
    {
        $h1 = $this->xpath->query('//h1');
        if (!$h1 || $h1->length === 0) {
            return '';
        }

        $h1El = $h1->item(0);
        $parent = $h1El->parentNode;
        if (!$parent) {
            return '';
        }

        // Check siblings within 3 positions of h1
        $siblings = $parent->childNodes;
        $h1Index = -1;
        $i = 0;
        foreach ($siblings as $sibling) {
            if ($sibling === $h1El) {
                $h1Index = $i;
                break;
            }
            $i++;
        }

        if ($h1Index === -1) {
            return '';
        }

        $checked = 0;
        foreach ($siblings as $sibling) {
            if ($sibling === $h1El) {
                continue;
            }
            if (!($sibling instanceof DOMElement)) {
                continue;
            }
            $text = trim($sibling->textContent ?? '');
            if (preg_match('/^by\s+(.+)/i', $text, $m)) {
                $words = count(array_filter(preg_split('/\s+/', $text) ?: []));
                if ($words <= 8) {
                    return trim($m[1]);
                }
            }
            if (++$checked >= 5) {
                break;
            }
        }

        return '';
    }

    private function stripByPrefix(string $text): string
    {
        if (preg_match('/^by\s+(.+)/i', $text, $m)) {
            return trim($m[1]);
        }
        return $text;
    }

    // ─── Published date ───────────────────────────────────────────────────────

    private function extractPublished(): string
    {
        $raw = $this->getMeta('article:published_time', 'property')
            ?? $this->getMeta('article:published', 'property')
            ?? $this->getMeta('date', 'name')
            ?? $this->getMeta('citation_date', 'name')
            ?? $this->getMeta('DC.date', 'name')
            ?? $this->getMeta('pubdate', 'name')
            ?? null;

        if ($raw) {
            return $this->normalizeDate($raw);
        }

        // Schema.org
        $schemaDate = $this->getSchemaValue(
            ['Article', 'NewsArticle', 'BlogPosting', 'WebPage', 'Event'],
            'datePublished'
        );
        if ($schemaDate) {
            return $this->normalizeDate($schemaDate);
        }

        // <time datetime>
        $timeNodes = $this->xpath->query('//time[@datetime]');
        if ($timeNodes && $timeNodes->length > 0) {
            $dt = $timeNodes->item(0)->getAttribute('datetime');
            if ($dt) {
                return $this->normalizeDate($dt);
            }
        }

        // Natural language dates in meta
        foreach ($this->metaTags as $tag) {
            $content = $tag['content'] ?? '';
            if ($content && preg_match(
                '/\b(?:Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)\b/i',
                $content
            )) {
                $parsed = $this->parseNaturalDate($content);
                if ($parsed) {
                    return $parsed;
                }
            }
        }

        return '';
    }

    private function normalizeDate(string $raw): string
    {
        $raw = trim($raw);
        if (!$raw) {
            return '';
        }

        // Already looks like ISO 8601
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $raw)) {
            // Try to parse to validate and normalize
            try {
                $dt = new \DateTime($raw);
                return $dt->format(\DateTime::ATOM);
            } catch (\Exception $e) {
                return $raw;
            }
        }

        return $this->parseNaturalDate($raw) ?? $raw;
    }

    private function parseNaturalDate(string $input): ?string
    {
        // "26 February 2025" or "26 Feb 2025"
        $formats = [
            'd F Y',
            'd M Y',
            'F d, Y',
            'M d, Y',
            'Y-m-d',
            'd/m/Y',
            'm/d/Y',
        ];

        $input = trim($input);

        foreach ($formats as $format) {
            $dt = \DateTime::createFromFormat($format, $input);
            if ($dt !== false) {
                return $dt->format(\DateTime::ATOM);
            }
        }

        // Fallback: PHP's strtotime
        $ts = strtotime($input);
        if ($ts !== false && $ts > 0) {
            return (new \DateTime('@' . $ts))->format(\DateTime::ATOM);
        }

        return null;
    }

    // ─── Image ────────────────────────────────────────────────────────────────

    private function extractImage(): string
    {
        $url = $this->getMeta('og:image', 'property')
            ?? $this->getMeta('og:image:url', 'property')
            ?? $this->getMeta('twitter:image', 'name')
            ?? $this->getMeta('twitter:image:src', 'name')
            ?? null;

        if ($url) {
            return $url;
        }

        // Schema.org image
        $schemaImage = $this->getSchemaValue(
            ['Article', 'NewsArticle', 'BlogPosting', 'WebPage'],
            'image'
        );
        if ($schemaImage) {
            if (is_string($schemaImage)) {
                return $schemaImage;
            }
            if (is_array($schemaImage) && isset($schemaImage['url'])) {
                return (string) $schemaImage['url'];
            }
        }

        // First large image in body
        $imgs = $this->xpath->query('//body//img[@src]');
        if ($imgs) {
            foreach ($imgs as $img) {
                if (!($img instanceof DOMElement)) {
                    continue;
                }
                $w = (int) $img->getAttribute('width');
                $h = (int) $img->getAttribute('height');
                if ($w >= 200 && $h >= 100) {
                    return $img->getAttribute('src');
                }
                // No dimensions — return first one
                if (!$w && !$h) {
                    return $img->getAttribute('src');
                }
            }
        }

        return '';
    }

    // ─── Site name ────────────────────────────────────────────────────────────

    private function extractSiteName(): string
    {
        $site = $this->getMeta('og:site_name', 'property') ?? '';
        if ($site) {
            return $site;
        }

        // Schema.org publisher
        $publisher = $this->getSchemaValue(
            ['Article', 'NewsArticle', 'BlogPosting', 'WebPage', 'Organization'],
            'publisher'
        );
        if ($publisher) {
            if (is_string($publisher)) {
                return $publisher;
            }
            if (is_array($publisher) && isset($publisher['name'])) {
                return (string) $publisher['name'];
            }
        }

        // Fallback: extract from <title> using separators
        $title = $this->getTitleElement() ?? '';
        foreach (['|', ' / ', ' · ', ' – ', ' — '] as $sep) {
            if (strpos($title, $sep) !== false) {
                $parts = explode($sep, $title);
                $last = trim(end($parts));
                if ($last && str_word_count($last) <= 4) {
                    return $last;
                }
            }
        }

        return '';
    }

    // ─── Domain ───────────────────────────────────────────────────────────────

    private function extractDomain(): string
    {
        $url = $this->url;

        if (!$url) {
            // Try og:url
            $url = $this->getMeta('og:url', 'property') ?? '';
        }
        if (!$url) {
            // Try canonical
            $canonical = $this->xpath->query('//link[@rel="canonical"][@href]');
            if ($canonical && $canonical->length > 0) {
                $url = $canonical->item(0)->getAttribute('href');
            }
        }

        if (!$url) {
            return '';
        }

        $host = parse_url($url, PHP_URL_HOST) ?? '';
        // Strip www.
        if (strpos($host, 'www.') === 0) {
            $host = substr($host, 4);
        }

        return $host;
    }

    // ─── Favicon ──────────────────────────────────────────────────────────────

    private function extractFavicon(): string
    {
        // Prefer shortcut icon, then icon
        foreach (['shortcut icon', 'icon'] as $rel) {
            $nodes = $this->xpath->query('//link[@rel="' . $rel . '"][@href]');
            if ($nodes && $nodes->length > 0) {
                $href = $nodes->item(0)->getAttribute('href');
                if ($href) {
                    return $this->url ? \Defuddle\UrlResolver::resolveUrl($href, $this->url) : $href;
                }
            }
        }

        // Fallback to /favicon.ico
        if ($this->url) {
            $parts = parse_url($this->url);
            if ($parts && isset($parts['scheme'], $parts['host'])) {
                return $parts['scheme'] . '://' . $parts['host'] . '/favicon.ico';
            }
        }

        return '';
    }

    // ─── Language ─────────────────────────────────────────────────────────────

    private function extractLanguage(): string
    {
        // <html lang>
        $html = $this->xpath->query('//html[@lang]');
        if ($html && $html->length > 0) {
            $lang = $html->item(0)->getAttribute('lang');
            if ($lang) {
                return $lang;
            }
        }

        // og:locale
        $locale = $this->getMeta('og:locale', 'property');
        if ($locale) {
            // Convert underscore to hyphen (en_US → en-US)
            return str_replace('_', '-', $locale);
        }

        // <meta http-equiv="Content-Language">
        $nodes = $this->xpath->query('//meta[@http-equiv="Content-Language"][@content]');
        if ($nodes && $nodes->length > 0) {
            return $nodes->item(0)->getAttribute('content');
        }

        return '';
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Get a meta tag's content by name or property.
     *
     * @param string $value   Value to match
     * @param string $attr    Attribute to match against ('name' or 'property')
     * @return string|null
     */
    private function getMeta(string $value, string $attr): ?string
    {
        foreach ($this->metaTags as $tag) {
            $tagAttr = $tag[$attr] ?? '';
            if (strcasecmp($tagAttr, $value) === 0) {
                $content = $tag['content'] ?? '';
                return $content !== '' ? $content : null;
            }
        }
        return null;
    }

    /**
     * Get a property from the first matching schema.org item type.
     *
     * @param string[] $types
     * @param string   $property
     * @return mixed
     */
    private function getSchemaValue(array $types, string $property)
    {
        if (!$this->schemaOrgData) {
            return null;
        }

        foreach ($this->schemaOrgData as $item) {
            if (!is_array($item)) {
                continue;
            }

            $itemType = $item['@type'] ?? '';
            // Match if any of the types matches (or if it's a generic item)
            if (!in_array($itemType, $types, true) && $itemType !== '') {
                continue;
            }

            $val = $item[$property] ?? null;
            if ($val !== null && $val !== '') {
                return $val;
            }
        }

        return null;
    }

    /**
     * Collect all <meta> tags from a document.
     *
     * @param DOMDocument $doc
     * @return array
     */
    public static function collectMetaTags(DOMDocument $doc): array
    {
        $tags = [];
        $metas = $doc->getElementsByTagName('meta');
        foreach ($metas as $meta) {
            if (!($meta instanceof DOMElement)) {
                continue;
            }
            $content = $meta->getAttribute('content');
            if ($content === '') {
                continue;
            }
            $tags[] = [
                'name'     => $meta->getAttribute('name') ?: null,
                'property' => $meta->getAttribute('property') ?: null,
                'content'  => html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            ];
        }
        return $tags;
    }
}
