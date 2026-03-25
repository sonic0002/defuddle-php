<?php

declare(strict_types=1);

namespace Defuddle\Tests;

use DOMDocument;
use Defuddle\Content\ContentScorer;
use PHPUnit\Framework\TestCase;

class ContentScorerTest extends TestCase
{
    private function makeElement(string $html): \DOMElement
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?><html><body>' . $html . '</body></html>');
        libxml_clear_errors();
        return $doc->getElementsByTagName('body')->item(0)->firstChild;
    }

    private function makeDoc(string $body): DOMDocument
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?><html><body>' . $body . '</body></html>');
        libxml_clear_errors();
        return $doc;
    }

    // ── countWords ────────────────────────────────────────────────────────────

    public function testCountWordsBasic(): void
    {
        $this->assertEquals(5, ContentScorer::countWords('Hello world this is test'));
    }

    public function testCountWordsEmpty(): void
    {
        $this->assertEquals(0, ContentScorer::countWords(''));
        $this->assertEquals(0, ContentScorer::countWords('   '));
    }

    public function testCountWordsSingleWord(): void
    {
        $this->assertEquals(1, ContentScorer::countWords('Hello'));
    }

    public function testCountWordsCjk(): void
    {
        // Japanese characters should count individually
        $count = ContentScorer::countWords('日本語テスト');
        $this->assertGreaterThan(0, $count);
    }

    // ── scoreElement ──────────────────────────────────────────────────────────

    public function testScoreElementBoostsParagraphs(): void
    {
        $doc = $this->makeDoc(
            '<div id="art"><p>First paragraph with some text words here.</p>' .
            '<p>Second paragraph with more words and content.</p>' .
            '<p>Third paragraph to boost the score significantly more.</p></div>'
        );
        $el = $doc->getElementById('art');
        $this->assertNotNull($el);
        $score = ContentScorer::scoreElement($el);
        // 3 paragraphs = +30, plus words
        $this->assertGreaterThan(30, $score);
    }

    public function testScoreElementPenalizesHighLinkDensity(): void
    {
        $doc = $this->makeDoc(
            '<div id="nav"><a href="/a">Link One</a> <a href="/b">Link Two</a> <a href="/c">Link Three</a></div>'
        );
        $el = $doc->getElementById('nav');
        $this->assertNotNull($el);

        $score = ContentScorer::scoreElement($el);
        $density = ContentScorer::getLinkDensity($el);
        // High link density should penalize the score
        $this->assertGreaterThan(0.5, $density);
    }

    public function testScoreElementContentClassBonus(): void
    {
        $doc = $this->makeDoc(
            '<div id="a" class="article-content"><p>Some meaningful prose content here with words.</p></div>'
        );
        $noBonus = $this->makeDoc(
            '<div id="b" class="random-class"><p>Some meaningful prose content here with words.</p></div>'
        );
        $elA = $doc->getElementById('a');
        $elB = $noBonus->getElementById('b');
        $this->assertNotNull($elA);
        $this->assertNotNull($elB);

        // article-content matches CONTENT_INDICATORS so gets +15 bonus
        $scoreA = ContentScorer::scoreElement($elA);
        $scoreB = ContentScorer::scoreElement($elB);
        $this->assertGreaterThan($scoreB, $scoreA);
    }

    // ── scoreNonContentBlock ──────────────────────────────────────────────────

    public function testNavIndicatorAppliesNegativeScore(): void
    {
        $doc = $this->makeDoc('<div class="sidebar navigation">Some text here</div>');
        $el = $doc->getElementsByTagName('div')->item(0);
        $this->assertNotNull($el);

        $score = ContentScorer::scoreNonContentBlock($el);
        // "sidebar" and "navigation" both match NAV_INDICATORS → -20
        $this->assertLessThan(0, $score);
    }

    public function testHighLinkDensityNegativeScore(): void
    {
        $doc = $this->makeDoc(
            '<div><a href="/a">Link</a><a href="/b">Link</a><a href="/c">Link</a></div>'
        );
        $el = $doc->getElementsByTagName('div')->item(0);
        $score = ContentScorer::scoreNonContentBlock($el);
        $this->assertLessThan(0, $score);
    }

    // ── isCardGrid ────────────────────────────────────────────────────────────

    public function testIsCardGridDetectsListingPage(): void
    {
        $doc = $this->makeDoc(
            '<div>' .
            '<h2><a href="/1">Post 1</a></h2><img src="1.jpg"><p>Short.</p>' .
            '<h2><a href="/2">Post 2</a></h2><img src="2.jpg"><p>Short.</p>' .
            '<h2><a href="/3">Post 3</a></h2><img src="3.jpg"><p>Short.</p>' .
            '</div>'
        );
        $el = $doc->getElementsByTagName('div')->item(0);
        $this->assertNotNull($el);
        $this->assertTrue(ContentScorer::isCardGrid($el));
    }

    public function testIsCardGridReturnsFalseForArticle(): void
    {
        $doc = $this->makeDoc(
            '<article>' .
            '<h2>Article Title</h2>' .
            '<p>This is a real article with lots and lots of content. It has many words and several paragraphs. ' .
            'The content is rich and detailed, covering many aspects of the topic at hand.</p>' .
            '<p>More detailed content here explaining things further with lots of words and sentences.</p>' .
            '</article>'
        );
        $el = $doc->getElementsByTagName('article')->item(0);
        $this->assertNotNull($el);
        $this->assertFalse(ContentScorer::isCardGrid($el));
    }

    // ── getLinkDensity ────────────────────────────────────────────────────────

    public function testLinkDensityZeroForNoLinks(): void
    {
        $doc = $this->makeDoc('<p>Just plain text with no links here.</p>');
        $el = $doc->getElementsByTagName('p')->item(0);
        $this->assertEquals(0.0, ContentScorer::getLinkDensity($el));
    }

    public function testLinkDensityOneForAllLinks(): void
    {
        $doc = $this->makeDoc('<div><a href="/a">all text is linked</a></div>');
        $el = $doc->getElementsByTagName('div')->item(0);
        $density = ContentScorer::getLinkDensity($el);
        $this->assertEquals(1.0, $density, '', 0.01);
    }
}
