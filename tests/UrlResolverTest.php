<?php

declare(strict_types=1);

namespace Defuddle\Tests;

use Defuddle\UrlResolver;
use PHPUnit\Framework\TestCase;

class UrlResolverTest extends TestCase
{
    // ── resolveUrl ────────────────────────────────────────────────────────────

    public function testAbsoluteUrlUnchanged(): void
    {
        $result = UrlResolver::resolveUrl('https://other.com/page', 'https://example.com/');
        $this->assertEquals('https://other.com/page', $result);
    }

    public function testProtocolRelativeUrl(): void
    {
        $result = UrlResolver::resolveUrl('//cdn.example.com/image.png', 'https://example.com/');
        $this->assertEquals('https://cdn.example.com/image.png', $result);
    }

    public function testAbsolutePath(): void
    {
        $result = UrlResolver::resolveUrl('/images/photo.jpg', 'https://example.com/articles/test');
        $this->assertEquals('https://example.com/images/photo.jpg', $result);
    }

    public function testRelativePath(): void
    {
        $result = UrlResolver::resolveUrl('photo.jpg', 'https://example.com/articles/test.html');
        $this->assertEquals('https://example.com/articles/photo.jpg', $result);
    }

    public function testRelativePathWithDotDot(): void
    {
        $result = UrlResolver::resolveUrl('../images/photo.jpg', 'https://example.com/articles/test.html');
        $this->assertEquals('https://example.com/images/photo.jpg', $result);
    }

    public function testFragmentOnlyUnchanged(): void
    {
        $result = UrlResolver::resolveUrl('#section', 'https://example.com/page');
        $this->assertEquals('#section', $result);
    }

    public function testJavascriptSchemeUnchanged(): void
    {
        $result = UrlResolver::resolveUrl('javascript:void(0)', 'https://example.com/');
        $this->assertEquals('javascript:void(0)', $result);
    }

    public function testDataUriUnchanged(): void
    {
        $result = UrlResolver::resolveUrl('data:image/png;base64,abc', 'https://example.com/');
        $this->assertEquals('data:image/png;base64,abc', $result);
    }

    // ── resolveSrcset ─────────────────────────────────────────────────────────

    public function testSrcsetMultipleWidths(): void
    {
        $srcset = 'image-300.jpg 300w, image-600.jpg 600w';
        $result = UrlResolver::resolveSrcset($srcset, 'https://example.com/blog/post.html');
        $this->assertStringContainsString('https://example.com/blog/image-300.jpg 300w', $result);
        $this->assertStringContainsString('https://example.com/blog/image-600.jpg 600w', $result);
    }

    public function testSrcsetAbsoluteUrlsUnchanged(): void
    {
        $srcset = 'https://cdn.com/img-300.jpg 300w, https://cdn.com/img-600.jpg 600w';
        $result = UrlResolver::resolveSrcset($srcset, 'https://example.com/');
        $this->assertStringContainsString('https://cdn.com/img-300.jpg', $result);
        $this->assertStringContainsString('https://cdn.com/img-600.jpg', $result);
    }

    // ── resolve (DOMElement) ──────────────────────────────────────────────────

    public function testResolvesHrefInDocument(): void
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?><html><body><a href="/about">About</a></body></html>');
        libxml_clear_errors();

        $body = $doc->getElementsByTagName('body')->item(0);
        UrlResolver::resolve($body, $doc, 'https://example.com/page');

        $link = $doc->getElementsByTagName('a')->item(0);
        $this->assertEquals('https://example.com/about', $link->getAttribute('href'));
    }

    public function testRespectsBaseHrefElement(): void
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML(
            '<?xml encoding="utf-8" ?><html><head><base href="https://static.example.com/"></head>' .
            '<body><img src="photo.jpg"></body></html>'
        );
        libxml_clear_errors();

        $body = $doc->getElementsByTagName('body')->item(0);
        UrlResolver::resolve($body, $doc, 'https://example.com/page');

        $img = $doc->getElementsByTagName('img')->item(0);
        $this->assertEquals('https://static.example.com/photo.jpg', $img->getAttribute('src'));
    }

    public function testPreservesAbsoluteHref(): void
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML(
            '<?xml encoding="utf-8" ?><html><body><a href="https://other.com/page">External</a></body></html>'
        );
        libxml_clear_errors();

        $body = $doc->getElementsByTagName('body')->item(0);
        UrlResolver::resolve($body, $doc, 'https://example.com/page');

        $link = $doc->getElementsByTagName('a')->item(0);
        $this->assertEquals('https://other.com/page', $link->getAttribute('href'));
    }
}
