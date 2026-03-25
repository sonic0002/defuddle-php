<?php

declare(strict_types=1);

namespace Defuddle\Tests;

use Defuddle\Content\ContentFinder;
use PHPUnit\Framework\TestCase;

class ContentFinderTest extends TestCase
{
    private function makeDoc(string $html): \DOMDocument
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_clear_errors();
        return $doc;
    }

    public function testPrefersArticleOverBody(): void
    {
        $doc = $this->makeDoc(
            '<html><body>' .
            '<nav>Navigation</nav>' .
            '<article id="art">' .
            '<p>Main article content with enough text to score well and have multiple paragraphs here.</p>' .
            '<p>Second paragraph with more content to ensure sufficient word count for scoring.</p>' .
            '</article>' .
            '<footer>Footer content</footer>' .
            '</body></html>'
        );

        $el = ContentFinder::find($doc);
        $this->assertNotNull($el);
        $this->assertEquals('article', strtolower($el->tagName));
    }

    public function testPrefersPostContentOverMain(): void
    {
        $doc = $this->makeDoc(
            '<html><body>' .
            '<main>' .
            '<div class="post-content" id="pc">' .
            '<p>Specific content area with meaningful text for scoring purposes here.</p>' .
            '<p>Second paragraph with plenty of words to ensure proper scoring.</p>' .
            '</div>' .
            '<div class="sidebar">Links links links links links links links</div>' .
            '</main>' .
            '</body></html>'
        );

        $el = ContentFinder::find($doc);
        $this->assertNotNull($el);
        // Should prefer .post-content over main since it's more specific
        $class = $el->getAttribute('class') ?? '';
        $this->assertStringContainsString('post-content', $class);
    }

    public function testFallsBackToBody(): void
    {
        // A page with no semantic elements, just divs
        $doc = $this->makeDoc(
            '<html><body>' .
            '<p>Just some text content that does not have proper semantic structure.</p>' .
            '</body></html>'
        );

        $el = ContentFinder::find($doc);
        $this->assertNotNull($el);
        // Should return some element (body or a block element)
        $this->assertInstanceOf(\DOMElement::class, $el);
    }

    public function testHighScoredDivPreferredOverLowScoredSibling(): void
    {
        $doc = $this->makeDoc(
            '<html><body>' .
            '<div id="wrapper">' .
            '<div id="content-area">' .
            '<p>Main content here with sufficient text for scoring. Multiple sentences of real prose content.</p>' .
            '<p>Additional paragraph to boost the word count and paragraph score significantly for this element.</p>' .
            '<p>Third paragraph with even more detailed content about the topic at hand being discussed here.</p>' .
            '</div>' .
            '<div id="ads"><a href="/a">Ad</a><a href="/b">Ad</a><a href="/c">Ad</a></div>' .
            '</div>' .
            '</body></html>'
        );

        $el = ContentFinder::find($doc);
        $this->assertNotNull($el);
        // content-area or wrapper should win, not ads
        $id = $el->getAttribute('id') ?? '';
        $this->assertNotEquals('ads', $id);
    }

    public function testFindsMainRole(): void
    {
        $doc = $this->makeDoc(
            '<html><body>' .
            '<div role="main" id="m">' .
            '<p>The main content is here with lots of words and multiple paragraphs.</p>' .
            '<p>Second paragraph continuing the discussion with many more words.</p>' .
            '</div>' .
            '</body></html>'
        );

        $el = ContentFinder::find($doc);
        $this->assertNotNull($el);
        $role = $el->getAttribute('role') ?? '';
        $id   = $el->getAttribute('id') ?? '';
        // Either the div[role=main] or body — but should not return an unrelated element
        $this->assertTrue($role === 'main' || $id === 'm' || strtolower($el->tagName) === 'body');
    }
}
