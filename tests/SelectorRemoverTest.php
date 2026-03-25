<?php

declare(strict_types=1);

namespace Defuddle\Tests;

use Defuddle\Removals\SelectorRemover;
use PHPUnit\Framework\TestCase;

class SelectorRemoverTest extends TestCase
{
    private function makeDoc(string $body): \DOMDocument
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?><html><body>' . $body . '</body></html>');
        libxml_clear_errors();
        return $doc;
    }

    private function bodyHtml(\DOMDocument $doc): string
    {
        $body = $doc->getElementsByTagName('body')->item(0);
        $html = '';
        foreach ($body->childNodes as $child) {
            $html .= $doc->saveHTML($child);
        }
        return $html;
    }

    // ── Exact selectors ───────────────────────────────────────────────────────

    public function testRemovesNavElement(): void
    {
        $doc = $this->makeDoc('<nav id="nav">Navigation</nav><article id="art">Content</article>');
        SelectorRemover::removeExact($doc);

        $this->assertNull($doc->getElementById('nav'));
        $this->assertNotNull($doc->getElementById('art'));
    }

    public function testRemovesHeaderElement(): void
    {
        $doc = $this->makeDoc('<header id="h">Header</header><main id="m">Content</main>');
        SelectorRemover::removeExact($doc);

        $this->assertNull($doc->getElementById('h'));
        $this->assertNotNull($doc->getElementById('m'));
    }

    public function testRemovesFooterElement(): void
    {
        $doc = $this->makeDoc('<footer id="f">Footer</footer><article id="a">Content</article>');
        SelectorRemover::removeExact($doc);

        $this->assertNull($doc->getElementById('f'));
        $this->assertNotNull($doc->getElementById('a'));
    }

    public function testRemovesStyleAndScript(): void
    {
        $doc = $this->makeDoc(
            '<style>body{color:red}</style>' .
            '<script>var x=1;</script>' .
            '<p id="p">Content</p>'
        );
        SelectorRemover::removeExact($doc);

        $this->assertEquals(0, $doc->getElementsByTagName('style')->length);
        $this->assertEquals(0, $doc->getElementsByTagName('script')->length);
        $this->assertNotNull($doc->getElementById('p'));
    }

    public function testPreservesYoutubeIframe(): void
    {
        $doc = $this->makeDoc(
            '<iframe id="yt" src="https://www.youtube.com/embed/abc123"></iframe>' .
            '<iframe id="ad" src="https://ads.example.com/tracker"></iframe>'
        );
        SelectorRemover::removeExact($doc);

        $this->assertNotNull($doc->getElementById('yt'));
        $this->assertNull($doc->getElementById('ad'));
    }

    public function testPreservesVimeoIframe(): void
    {
        $doc = $this->makeDoc(
            '<iframe id="vim" src="https://player.vimeo.com/video/123"></iframe>' .
            '<iframe id="other" src="https://tracker.com/pixel"></iframe>'
        );
        SelectorRemover::removeExact($doc);

        $this->assertNotNull($doc->getElementById('vim'));
        $this->assertNull($doc->getElementById('other'));
    }

    public function testProtectsMainContent(): void
    {
        $doc = $this->makeDoc(
            '<nav id="nav">Navigation</nav>' .
            '<footer id="f">Footer</footer>' .
            '<article id="art">Content</article>'
        );

        $mainContent = $doc->getElementById('art');
        SelectorRemover::removeExact($doc, $mainContent);

        $this->assertNull($doc->getElementById('nav'));
        $this->assertNull($doc->getElementById('f'));
        $this->assertNotNull($doc->getElementById('art'));
    }

    // ── Partial selectors ─────────────────────────────────────────────────────

    public function testRemovesSidebarContentByPartialClass(): void
    {
        // "sidebar-content" is in PARTIAL_SELECTORS
        $doc = $this->makeDoc(
            '<div id="sb" class="sidebar-content">Sidebar</div>' .
            '<div id="mc" class="main-content">Content</div>'
        );
        SelectorRemover::removePartial($doc);

        $this->assertNull($doc->getElementById('sb'));
        $this->assertNotNull($doc->getElementById('mc'));
    }

    public function testRemovesNewsletterByPartialClass(): void
    {
        $doc = $this->makeDoc(
            '<div id="nl" class="newsletter-signup-box">Subscribe!</div>' .
            '<article id="a">Article content here.</article>'
        );
        SelectorRemover::removePartial($doc);

        $this->assertNull($doc->getElementById('nl'));
        $this->assertNotNull($doc->getElementById('a'));
    }

    public function testRemovesRelatedPostsByPartialClass(): void
    {
        $doc = $this->makeDoc(
            '<div id="rp" class="related-posts">Related posts here</div>' .
            '<article id="a">Main content here.</article>'
        );
        SelectorRemover::removePartial($doc);

        $this->assertNull($doc->getElementById('rp'));
        $this->assertNotNull($doc->getElementById('a'));
    }

    public function testRemovesByDataTestIdAttribute(): void
    {
        $doc = $this->makeDoc(
            '<div id="x" data-testid="newsletter-signup">Subscribe</div>' .
            '<div id="y">Content</div>'
        );
        SelectorRemover::removePartial($doc);

        $this->assertNull($doc->getElementById('x'));
        $this->assertNotNull($doc->getElementById('y'));
    }

    public function testSkipsCodeElements(): void
    {
        // "nav" in class of a <code> element should not be removed
        $doc = $this->makeDoc(
            '<pre id="code"><code class="language-nav">code here</code></pre>' .
            '<p id="p">Content</p>'
        );
        SelectorRemover::removePartial($doc);

        $this->assertNotNull($doc->getElementById('code'));
        $this->assertNotNull($doc->getElementById('p'));
    }
}
