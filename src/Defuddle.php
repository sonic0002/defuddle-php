<?php

declare(strict_types=1);

namespace Defuddle;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Defuddle\Content\ContentFinder;
use Defuddle\Content\ContentScorer;
use Defuddle\Metadata\MetadataExtractor;
use Defuddle\Metadata\SchemaOrgExtractor;
use Defuddle\Removals\ContentPatternRemover;
use Defuddle\Removals\HiddenRemover;
use Defuddle\Removals\SelectorRemover;
use Defuddle\Removals\SmallImageRemover;

class Defuddle
{
    /** @var string Raw HTML input */
    private $html;

    /** @var string|null Page URL */
    private $url;

    /** @var array|null Cached schema.org data (extracted from original doc) */
    private $schemaOrgData = null;

    /** @var bool */
    private $schemaExtracted = false;

    /** @var array|null Cached meta tags */
    private $metaTags = null;

    /** @var array|null Cached metadata */
    private $metadata = null;

    /**
     * @param string      $html  Full HTML page content
     * @param string|null $url   Page URL (used for relative URL resolution and domain extraction)
     */
    public function __construct(string $html, ?string $url = null)
    {
        $this->html = $html;
        $this->url = $url;
    }

    /**
     * Parse the HTML and extract main content with metadata.
     *
     * @param DefuddleOptions|null $options
     * @return DefuddleResult
     */
    public function parse(?DefuddleOptions $options = null): DefuddleResult
    {
        if ($options === null) {
            $options = new DefuddleOptions();
        }
        if ($this->url) {
            $options->url = $this->url;
        }

        // First pass: full extraction
        $result = $this->parseInternal($options);

        // Retry 1: if very little content, try without partial selectors
        if ($result->wordCount < 200) {
            $retryOpts = clone $options;
            $retryOpts->removePartialSelectors = false;
            $retryResult = $this->parseInternal($retryOpts);
            // Only use retry if it produced significantly more content (2x+)
            if ($retryResult->wordCount > $result->wordCount * 2) {
                $result = $retryResult;
            }
        }

        // Retry 2: if still very little content, try without hidden removal
        if ($result->wordCount < 50) {
            $retryOpts = clone $options;
            $retryOpts->removeHidden = false;
            $hiddenRetry = $this->parseInternal($retryOpts);
            if ($hiddenRetry->wordCount > $result->wordCount * 2) {
                $result = $hiddenRetry;
            }
        }

        // Retry 3: index/listing page — disable scoring and partial selectors
        if ($result->wordCount < 50) {
            $retryOpts = clone $options;
            $retryOpts->scoreContent = false;
            $retryOpts->removePartialSelectors = false;
            $retryOpts->removeContentPatterns = false;
            $indexRetry = $this->parseInternal($retryOpts);
            if ($indexRetry->wordCount > $result->wordCount) {
                $result = $indexRetry;
            }
        }

        return $result;
    }

    /**
     * Internal parse implementation. Re-parses raw HTML for each retry attempt.
     *
     * @param DefuddleOptions $opts
     * @return DefuddleResult
     */
    private function parseInternal(DefuddleOptions $opts): DefuddleResult
    {
        $startTime = microtime(true);

        // Parse HTML into DOMDocument
        $doc = $this->loadHtml($this->html);

        if (!$doc->documentElement) {
            return $this->emptyResult($opts->url ?? '');
        }

        // Cache schema.org data from original doc (before scripts are removed)
        if (!$this->schemaExtracted) {
            $this->schemaOrgData = SchemaOrgExtractor::extract($doc);
            $this->schemaExtracted = true;
        }

        // Cache meta tags and metadata (consistent across retries)
        if ($this->metaTags === null) {
            $this->metaTags = MetadataExtractor::collectMetaTags($doc);
        }

        if ($this->metadata === null) {
            $extractor = new MetadataExtractor($doc, $opts->url, $this->schemaOrgData, $this->metaTags);
            $this->metadata = $extractor->extract();
        }

        $metadata = $this->metadata;
        $metaTags = $this->metaTags;

        // ── Find main content ─────────────────────────────────────────────────

        $mainContent = null;

        if ($opts->contentSelector) {
            $xpath = new DOMXPath($doc);
            try {
                $converter = new \Symfony\Component\CssSelector\CssSelectorConverter();
                $xpathExpr = $converter->toXPath($opts->contentSelector);
                $nodes = $xpath->query($xpathExpr);
                if ($nodes && $nodes->length > 0) {
                    $mainContent = $nodes->item(0) instanceof DOMElement ? $nodes->item(0) : null;
                }
            } catch (\Exception $e) {
            }
        }

        if (!$mainContent) {
            $mainContent = ContentFinder::find($doc);
        }

        if (!$mainContent) {
            $body = $doc->getElementsByTagName('body')->item(0);
            $content = $body instanceof DOMElement ? $doc->saveHTML($body) : '';
            return $this->buildResult($content, $metadata, $metaTags, $startTime);
        }

        // ── Removal pipeline ──────────────────────────────────────────────────

        if ($opts->removeSmallImages) {
            SmallImageRemover::remove($doc, $opts->debug);
        }

        if ($opts->removeHidden) {
            HiddenRemover::remove($doc, $opts->debug);
        }

        if ($opts->removeExactSelectors) {
            SelectorRemover::removeExact($doc, $mainContent, $opts->debug);
        }

        if ($opts->removePartialSelectors) {
            SelectorRemover::removePartial($doc, $mainContent, $opts->debug);
        }

        if ($opts->scoreContent) {
            ContentScorer::scoreAndRemove($doc, $mainContent, $opts->debug);
        }

        if ($opts->removeContentPatterns) {
            ContentPatternRemover::remove($mainContent, $opts->debug, $opts->url ?? '');
        }

        // ── Standardize ───────────────────────────────────────────────────────

        if ($opts->standardize) {
            Standardizer::standardize($mainContent, $opts->debug);
        }

        // ── Resolve URLs ──────────────────────────────────────────────────────

        if ($opts->url) {
            UrlResolver::resolve($mainContent, $doc, $opts->url);
        }

        // ── Build result ──────────────────────────────────────────────────────

        $content = $doc->saveHTML($mainContent);
        return $this->buildResult($content, $metadata, $metaTags, $startTime);
    }

    /**
     * Parse an HTML string into a DOMDocument.
     *
     * @param string $html
     * @return DOMDocument
     */
    private function loadHtml(string $html): DOMDocument
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->substituteEntities = false;

        $previousErrors = libxml_use_internal_errors(true);

        // Ensure UTF-8 encoding is respected
        $charset = '<?xml encoding="utf-8" ?>';
        $doc->loadHTML($charset . $html, LIBXML_NONET);

        libxml_clear_errors();
        libxml_use_internal_errors($previousErrors);

        return $doc;
    }

    /**
     * Build a DefuddleResult from extracted content.
     *
     * @param string $content   Serialized HTML
     * @param array  $metadata
     * @param array  $metaTags
     * @param float  $startTime microtime(true) at start
     * @return DefuddleResult
     */
    private function buildResult(string $content, array $metadata, array $metaTags, float $startTime): DefuddleResult
    {
        $result = new DefuddleResult();
        $result->content     = $content;
        $result->title       = $metadata['title'] ?? '';
        $result->description = $metadata['description'] ?? '';
        $result->author      = $metadata['author'] ?? '';
        $result->published   = $metadata['published'] ?? '';
        $result->site        = $metadata['site'] ?? '';
        $result->domain      = $metadata['domain'] ?? '';
        $result->favicon     = $metadata['favicon'] ?? '';
        $result->image       = $metadata['image'] ?? '';
        $result->language    = $metadata['language'] ?? '';
        $result->schemaOrgData = $this->schemaOrgData;
        $result->metaTags    = $metaTags;
        $result->wordCount   = $this->countHtmlWords($content);
        $result->parseTime   = round((microtime(true) - $startTime) * 1000, 2);

        return $result;
    }

    /**
     * Create an empty result for broken/empty documents.
     *
     * @param string $url
     * @return DefuddleResult
     */
    private function emptyResult(string $url): DefuddleResult
    {
        $result = new DefuddleResult();
        if ($url) {
            $host = parse_url($url, PHP_URL_HOST) ?? '';
            $result->domain = strpos($host, 'www.') === 0 ? substr($host, 4) : $host;
        }
        return $result;
    }

    /**
     * Count words in an HTML string (strips tags first).
     *
     * @param string $html
     * @return int
     */
    private function countHtmlWords(string $html): int
    {
        $text = preg_replace('/<[^>]+>/', ' ', $html) ?? $html;
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return ContentScorer::countWords($text);
    }
}
