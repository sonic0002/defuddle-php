<?php

declare(strict_types=1);

namespace Defuddle\Tests;

use Defuddle\Defuddle;
use Defuddle\DefuddleOptions;
use Defuddle\DefuddleResult;
use PHPUnit\Framework\TestCase;

class DefuddleTest extends TestCase
{
    private function parse(string $html, ?string $url = 'https://example.com/'): DefuddleResult
    {
        return (new Defuddle($html, $url))->parse();
    }

    // ── Basic extraction ──────────────────────────────────────────────────────

    public function testReturnsDefuddleResult(): void
    {
        $html = '<html><head><title>Test</title></head><body><p>Hello</p></body></html>';
        $result = $this->parse($html);
        $this->assertInstanceOf(DefuddleResult::class, $result);
    }

    public function testResultHasAllFields(): void
    {
        $html = '<!DOCTYPE html><html lang="en"><head>' .
                '<title>Test Article | My Site</title>' .
                '<meta property="og:title" content="Test Article">' .
                '<meta property="og:description" content="A test description.">' .
                '<meta property="og:site_name" content="My Site">' .
                '<meta property="og:image" content="https://example.com/image.jpg">' .
                '</head><body>' .
                '<article>' .
                '<p>Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore.</p>' .
                '<p>Duis aute irure dolor in reprehenderit in voluptate velit esse cillum dolore eu fugiat nulla.</p>' .
                '</article>' .
                '</body></html>';

        $result = $this->parse($html);

        $this->assertNotEmpty($result->content);
        $this->assertNotEmpty($result->title);
        $this->assertGreaterThan(0, $result->wordCount);
        $this->assertGreaterThan(0, $result->parseTime);
        $this->assertIsArray($result->metaTags);
    }

    public function testParsedTitleFromOgMeta(): void
    {
        $html = '<html><head>' .
                '<meta property="og:title" content="My Article Title">' .
                '<meta property="og:site_name" content="Example Site">' .
                '</head><body><p>Content here with words.</p></body></html>';

        $result = $this->parse($html);
        $this->assertEquals('My Article Title', $result->title);
        $this->assertEquals('Example Site', $result->site);
    }

    // ── Nav/footer removal ────────────────────────────────────────────────────

    public function testNavNotInContent(): void
    {
        $html = '<!DOCTYPE html><html><body>' .
                '<nav id="nav"><a href="/">Home</a><a href="/about">About</a></nav>' .
                '<article>' .
                '<p>Main article content here with lots of words and several paragraphs.</p>' .
                '<p>Second paragraph of the article continues the story here with text.</p>' .
                '</article>' .
                '<footer id="footer"><p>Copyright 2025</p></footer>' .
                '</body></html>';

        $result = $this->parse($html);
        $this->assertStringNotContainsString('<nav', $result->content);
        $this->assertStringNotContainsString('<footer', $result->content);
    }

    public function testArticleContentPreserved(): void
    {
        $html = '<!DOCTYPE html><html><body>' .
                '<nav>Navigation</nav>' .
                '<article>' .
                '<h2>Article Heading</h2>' .
                '<p id="p1">Main article text paragraph one with real content here.</p>' .
                '<p id="p2">Main article text paragraph two continues here with more.</p>' .
                '</article>' .
                '</body></html>';

        $result = $this->parse($html);
        $this->assertStringContainsString('Article Heading', $result->content);
        $this->assertStringContainsString('paragraph one', $result->content);
        $this->assertStringContainsString('paragraph two', $result->content);
    }

    // ── Metadata extraction ───────────────────────────────────────────────────

    public function testExtractsDomain(): void
    {
        $result = $this->parse('<html><body><p>Content</p></body></html>', 'https://www.example.com/article');
        $this->assertEquals('example.com', $result->domain);
    }

    public function testExtractsLanguage(): void
    {
        $html = '<html lang="fr"><head></head><body><p>Le contenu est ici.</p></body></html>';
        $result = $this->parse($html, 'https://example.fr/');
        $this->assertEquals('fr', $result->language);
    }

    public function testParseTimeIsPositive(): void
    {
        $html = '<html><body><p>Test content here.</p></body></html>';
        $result = $this->parse($html);
        $this->assertGreaterThan(0, $result->parseTime);
    }

    // ── Schema.org ────────────────────────────────────────────────────────────

    public function testExtractsSchemaOrgData(): void
    {
        $json = json_encode([
            '@type' => 'Article',
            'headline' => 'Schema Headline',
            'author' => ['@type' => 'Person', 'name' => 'Schema Author'],
        ]);
        $html = '<html><head><script type="application/ld+json">' . $json . '</script></head>' .
                '<body><article><p>Article content here with words.</p></article></body></html>';

        $result = $this->parse($html);
        $this->assertNotNull($result->schemaOrgData);
        $this->assertIsArray($result->schemaOrgData);
    }

    // ── Meta tags ─────────────────────────────────────────────────────────────

    public function testCollectsMetaTags(): void
    {
        $html = '<html><head>' .
                '<meta property="og:title" content="Title">' .
                '<meta name="description" content="Description">' .
                '</head><body><p>Content</p></body></html>';

        $result = $this->parse($html);
        $this->assertIsArray($result->metaTags);
        $this->assertGreaterThan(0, count($result->metaTags));
    }

    // ── URL resolution ────────────────────────────────────────────────────────

    public function testRelativeUrlsResolved(): void
    {
        $html = '<!DOCTYPE html><html><body>' .
                '<article>' .
                '<p>Content with <a href="/about">a relative link</a> and words.</p>' .
                '<img src="/images/photo.jpg" alt="Photo">' .
                '</article>' .
                '</body></html>';

        $result = $this->parse($html, 'https://example.com/blog/post');

        $this->assertStringContainsString('https://example.com/about', $result->content);
        $this->assertStringContainsString('https://example.com/images/photo.jpg', $result->content);
    }

    // ── Word count ────────────────────────────────────────────────────────────

    public function testWordCountIsAccurate(): void
    {
        $html = '<!DOCTYPE html><html><body>' .
                '<article>' .
                '<p>One two three four five six seven eight nine ten.</p>' .
                '</article>' .
                '</body></html>';

        $result = $this->parse($html);
        // Word count should be around 10 (may vary due to HTML overhead)
        $this->assertGreaterThanOrEqual(8, $result->wordCount);
        $this->assertLessThanOrEqual(15, $result->wordCount);
    }

    // ── Empty/broken documents ────────────────────────────────────────────────

    public function testHandlesEmptyHtml(): void
    {
        $result = $this->parse('', 'https://example.com/');
        $this->assertInstanceOf(DefuddleResult::class, $result);
    }

    public function testHandlesMinimalHtml(): void
    {
        $result = $this->parse('<html><body></body></html>');
        $this->assertInstanceOf(DefuddleResult::class, $result);
    }

    // ── Options ───────────────────────────────────────────────────────────────

    public function testCustomOptionsRespected(): void
    {
        $html = '<!DOCTYPE html><html><body>' .
                '<nav>Navigation</nav>' .
                '<article><p>Content here with words in the article.</p></article>' .
                '</body></html>';

        $options = new DefuddleOptions();
        $options->removeExactSelectors = false;
        $options->removePartialSelectors = false;

        $result = (new Defuddle($html, 'https://example.com/'))->parse($options);
        $this->assertInstanceOf(DefuddleResult::class, $result);
    }

    public function testToArrayIncludesAllFields(): void
    {
        $html = '<html><head><title>Test</title></head><body><p>Content here.</p></body></html>';
        $result = $this->parse($html);
        $arr = $result->toArray();

        $this->assertArrayHasKey('content', $arr);
        $this->assertArrayHasKey('title', $arr);
        $this->assertArrayHasKey('description', $arr);
        $this->assertArrayHasKey('author', $arr);
        $this->assertArrayHasKey('published', $arr);
        $this->assertArrayHasKey('site', $arr);
        $this->assertArrayHasKey('domain', $arr);
        $this->assertArrayHasKey('favicon', $arr);
        $this->assertArrayHasKey('image', $arr);
        $this->assertArrayHasKey('language', $arr);
        $this->assertArrayHasKey('wordCount', $arr);
        $this->assertArrayHasKey('parseTime', $arr);
        $this->assertArrayHasKey('schemaOrgData', $arr);
        $this->assertArrayHasKey('metaTags', $arr);
    }
}
