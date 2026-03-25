<?php

declare(strict_types=1);

namespace Defuddle\Tests;

use Defuddle\Removals\ContentPatternRemover;
use PHPUnit\Framework\TestCase;

class ContentPatternRemoverTest extends TestCase
{
    private function makeContentEl(string $innerHtml): \DOMElement
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?><html><body><div id="root">' . $innerHtml . '</div></body></html>');
        libxml_clear_errors();
        return $doc->getElementById('root');
    }

    private function getHtml(\DOMElement $el): string
    {
        $doc = $el->ownerDocument;
        $html = '';
        foreach ($el->childNodes as $child) {
            $html .= $doc->saveHTML($child);
        }
        return $html;
    }

    public function testRemovesBreadcrumbList(): void
    {
        $el = $this->makeContentEl(
            '<ul id="bc"><li><a href="/">Home</a></li><li><a href="/blog">Blog</a></li><li>Current Article</li></ul>' .
            '<p id="content">Article content here with real text for reading.</p>'
        );
        ContentPatternRemover::remove($el);

        $doc = $el->ownerDocument;
        $this->assertNull($doc->getElementById('bc'));
        $this->assertNotNull($doc->getElementById('content'));
    }

    public function testRemovesAuthorByline(): void
    {
        $el = $this->makeContentEl(
            '<p id="by">By Jane Smith</p>' .
            '<p id="content">First paragraph of actual content with enough words to not be considered a byline.</p>'
        );
        ContentPatternRemover::remove($el);

        $doc = $el->ownerDocument;
        $byline = $doc->getElementById('by');
        // Byline should be removed
        $this->assertNull($byline);
        $this->assertNotNull($doc->getElementById('content'));
    }

    public function testRemovesBoilerplateSentences(): void
    {
        $el = $this->makeContentEl(
            '<p id="content">This is the main article text with many words and real content here.</p>' .
            '<p id="bp">This article appeared in The Daily News on Monday.</p>'
        );
        ContentPatternRemover::remove($el);

        $doc = $el->ownerDocument;
        $this->assertNull($doc->getElementById('bp'));
        $this->assertNotNull($doc->getElementById('content'));
    }

    public function testRemovesOriginallyPublishedBoilerplate(): void
    {
        $el = $this->makeContentEl(
            '<p id="content">Real article content with lots of words and substance here.</p>' .
            '<p id="bp">Originally published on ExampleBlog.com in January 2024.</p>'
        );
        ContentPatternRemover::remove($el);

        $doc = $el->ownerDocument;
        $this->assertNull($doc->getElementById('bp'));
        $this->assertNotNull($doc->getElementById('content'));
    }

    public function testPreservesRealContent(): void
    {
        $content = '<p id="p1">First paragraph with substantial content about the topic.</p>' .
                   '<p id="p2">Second paragraph continuing the discussion with more details.</p>' .
                   '<p id="p3">Third paragraph wrapping up the main points discussed here.</p>';

        $el = $this->makeContentEl($content);
        ContentPatternRemover::remove($el);

        $doc = $el->ownerDocument;
        $this->assertNotNull($doc->getElementById('p1'));
        $this->assertNotNull($doc->getElementById('p2'));
        $this->assertNotNull($doc->getElementById('p3'));
    }

    public function testRemovesHeroHeaderWithTime(): void
    {
        $el = $this->makeContentEl(
            '<div id="hero"><h1>Article Title</h1><time datetime="2025-01-15">January 15, 2025</time></div>' .
            '<p id="p1">First paragraph of actual article content with lots of words here.</p>' .
            '<p id="p2">Second paragraph continuing the article with more real content and words.</p>'
        );
        ContentPatternRemover::remove($el);

        $doc = $el->ownerDocument;
        // Hero div should be removed (heading + time near start, minimal prose)
        $this->assertNull($doc->getElementById('hero'));
        $this->assertNotNull($doc->getElementById('p1'));
    }
}
