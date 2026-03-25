<?php

declare(strict_types=1);

namespace Defuddle\Tests;

use Defuddle\Metadata\MetadataExtractor;
use Defuddle\Metadata\SchemaOrgExtractor;
use PHPUnit\Framework\TestCase;

class MetadataExtractorTest extends TestCase
{
    private function extract(string $html, ?string $url = 'https://example.com/'): array
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_clear_errors();

        $schemaData = SchemaOrgExtractor::extract($doc);
        $metaTags = MetadataExtractor::collectMetaTags($doc);
        $extractor = new MetadataExtractor($doc, $url, $schemaData, $metaTags);
        return $extractor->extract();
    }

    // ── Title ─────────────────────────────────────────────────────────────────

    public function testOgTitleTakesPriorityOverTitleElement(): void
    {
        $meta = $this->extract(
            '<html><head>' .
            '<meta property="og:title" content="OG Title">' .
            '<title>HTML Title | Site</title>' .
            '</head><body></body></html>'
        );
        $this->assertEquals('OG Title', $meta['title']);
    }

    public function testTitleCleanedWithPipe(): void
    {
        $meta = $this->extract(
            '<html><head>' .
            '<meta property="og:site_name" content="Site Name">' .
            '<title>My Great Article | Site Name</title>' .
            '</head><body></body></html>'
        );
        $this->assertEquals('My Great Article', $meta['title']);
    }

    public function testTitleCleanedWithEnDash(): void
    {
        $meta = $this->extract(
            '<html><head>' .
            '<meta property="og:site_name" content="Brand Name">' .
            '<title>Article Title – Brand Name</title>' .
            '</head><body></body></html>'
        );
        $this->assertEquals('Article Title', $meta['title']);
    }

    public function testTitleCleanedWithEmDash(): void
    {
        $meta = $this->extract(
            '<html><head>' .
            '<meta property="og:site_name" content="Brand Name">' .
            '<title>Article Title — Brand Name</title>' .
            '</head><body></body></html>'
        );
        $this->assertEquals('Article Title', $meta['title']);
    }

    public function testTitleNotCleanedWhenNoSiteName(): void
    {
        $meta = $this->extract(
            '<html><head><title>Full Article Title Here</title></head><body></body></html>'
        );
        $this->assertEquals('Full Article Title Here', $meta['title']);
    }

    // ── Description ───────────────────────────────────────────────────────────

    public function testOgDescriptionExtracted(): void
    {
        $meta = $this->extract(
            '<html><head><meta property="og:description" content="OG Description"></head><body></body></html>'
        );
        $this->assertEquals('OG Description', $meta['description']);
    }

    public function testMetaDescriptionFallback(): void
    {
        $meta = $this->extract(
            '<html><head><meta name="description" content="Meta description text"></head><body></body></html>'
        );
        $this->assertEquals('Meta description text', $meta['description']);
    }

    // ── Author ────────────────────────────────────────────────────────────────

    public function testAuthorFromMetaTag(): void
    {
        $meta = $this->extract(
            '<html><head><meta name="author" content="Jane Smith"></head><body></body></html>'
        );
        $this->assertEquals('Jane Smith', $meta['author']);
    }

    public function testAuthorFromBylineElement(): void
    {
        $meta = $this->extract(
            '<html><body>' .
            '<h1>My Article</h1>' .
            '<p class="byline">By Jane Smith</p>' .
            '<p>Article text here.</p>' .
            '</body></html>'
        );
        // Author should be extracted (with or without "By" prefix stripped)
        $this->assertNotEmpty($meta['author']);
        $this->assertStringContainsString('Jane Smith', $meta['author']);
    }

    public function testAuthorFromSchemaOrg(): void
    {
        $json = json_encode([
            '@type' => 'Article',
            'author' => ['@type' => 'Person', 'name' => 'Schema Author'],
        ]);
        $meta = $this->extract(
            '<html><head><script type="application/ld+json">' . $json . '</script></head><body></body></html>'
        );
        $this->assertEquals('Schema Author', $meta['author']);
    }

    // ── Published date ────────────────────────────────────────────────────────

    public function testPublishedFromArticlePublishedTime(): void
    {
        $meta = $this->extract(
            '<html><head><meta property="article:published_time" content="2025-01-15T10:00:00Z"></head><body></body></html>'
        );
        $this->assertStringContainsString('2025-01-15', $meta['published']);
    }

    public function testPublishedFromTimeElement(): void
    {
        $meta = $this->extract(
            '<html><body><time datetime="2025-03-20T12:00:00Z">March 20, 2025</time></body></html>'
        );
        $this->assertStringContainsString('2025-03-20', $meta['published']);
    }

    public function testPublishedEmptyWhenNotFound(): void
    {
        $meta = $this->extract(
            '<html><head><title>No Date Page</title></head><body></body></html>'
        );
        $this->assertEquals('', $meta['published']);
    }

    // ── Image ─────────────────────────────────────────────────────────────────

    public function testOgImageExtracted(): void
    {
        $meta = $this->extract(
            '<html><head><meta property="og:image" content="https://example.com/image.jpg"></head><body></body></html>'
        );
        $this->assertEquals('https://example.com/image.jpg', $meta['image']);
    }

    // ── Favicon ───────────────────────────────────────────────────────────────

    public function testFaviconFromLinkRel(): void
    {
        $meta = $this->extract(
            '<html><head><link rel="shortcut icon" href="/favicon.ico"></head><body></body></html>',
            'https://example.com/'
        );
        $this->assertStringContainsString('favicon.ico', $meta['favicon']);
    }

    public function testFaviconFallsBackToDefaultPath(): void
    {
        $meta = $this->extract(
            '<html><head><title>No Favicon</title></head><body></body></html>',
            'https://example.com/page'
        );
        $this->assertEquals('https://example.com/favicon.ico', $meta['favicon']);
    }

    // ── Language ──────────────────────────────────────────────────────────────

    public function testLanguageFromHtmlLangAttribute(): void
    {
        $meta = $this->extract(
            '<html lang="en-US"><head></head><body></body></html>'
        );
        $this->assertEquals('en-US', $meta['language']);
    }

    public function testLanguageFromOgLocale(): void
    {
        $meta = $this->extract(
            '<html><head><meta property="og:locale" content="en_US"></head><body></body></html>'
        );
        $this->assertEquals('en-US', $meta['language']);
    }

    public function testLanguageOgLocaleUnderscoreConversion(): void
    {
        $meta = $this->extract(
            '<html><head><meta property="og:locale" content="pt_BR"></head><body></body></html>'
        );
        $this->assertEquals('pt-BR', $meta['language']);
    }

    // ── Domain ────────────────────────────────────────────────────────────────

    public function testDomainStripsWww(): void
    {
        $meta = $this->extract(
            '<html><head></head><body></body></html>',
            'https://www.example.com/article'
        );
        $this->assertEquals('example.com', $meta['domain']);
    }

    public function testDomainWithoutWww(): void
    {
        $meta = $this->extract(
            '<html><head></head><body></body></html>',
            'https://blog.example.com/article'
        );
        $this->assertEquals('blog.example.com', $meta['domain']);
    }

    // ── Site name ─────────────────────────────────────────────────────────────

    public function testSiteFromOgSiteName(): void
    {
        $meta = $this->extract(
            '<html><head><meta property="og:site_name" content="My Blog"></head><body></body></html>'
        );
        $this->assertEquals('My Blog', $meta['site']);
    }
}
