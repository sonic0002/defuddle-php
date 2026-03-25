<?php

declare(strict_types=1);

namespace Defuddle\Tests;

use Defuddle\Removals\HiddenRemover;
use PHPUnit\Framework\TestCase;

class HiddenRemoverTest extends TestCase
{
    private function makeDoc(string $body): \DOMDocument
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?><html><body>' . $body . '</body></html>');
        libxml_clear_errors();
        return $doc;
    }

    public function testRemovesDisplayNoneInlineStyle(): void
    {
        $doc = $this->makeDoc('<div id="hidden" style="display:none">Hidden</div><div id="visible">Visible</div>');
        HiddenRemover::remove($doc);

        $this->assertNull($doc->getElementById('hidden'));
        $this->assertNotNull($doc->getElementById('visible'));
    }

    public function testRemovesVisibilityHiddenStyle(): void
    {
        $doc = $this->makeDoc('<div id="h" style="visibility:hidden">Hidden</div><div id="v">Visible</div>');
        HiddenRemover::remove($doc);

        $this->assertNull($doc->getElementById('h'));
        $this->assertNotNull($doc->getElementById('v'));
    }

    public function testRemovesHiddenAttribute(): void
    {
        $doc = $this->makeDoc('<div id="h" hidden>Hidden</div><div id="v">Visible</div>');
        HiddenRemover::remove($doc);

        $this->assertNull($doc->getElementById('h'));
        $this->assertNotNull($doc->getElementById('v'));
    }

    public function testRemovesAriaHidden(): void
    {
        $doc = $this->makeDoc('<span id="h" aria-hidden="true">Decorative</span><span id="v">Content</span>');
        HiddenRemover::remove($doc);

        $this->assertNull($doc->getElementById('h'));
        $this->assertNotNull($doc->getElementById('v'));
    }

    public function testRemovesHiddenCssClass(): void
    {
        $doc = $this->makeDoc('<div id="h" class="hidden other-class">Hidden</div><div id="v">Visible</div>');
        HiddenRemover::remove($doc);

        $this->assertNull($doc->getElementById('h'));
        $this->assertNotNull($doc->getElementById('v'));
    }

    public function testRemovesInvisibleCssClass(): void
    {
        $doc = $this->makeDoc('<div id="h" class="invisible">Hidden</div><div id="v">Visible</div>');
        HiddenRemover::remove($doc);

        $this->assertNull($doc->getElementById('h'));
        $this->assertNotNull($doc->getElementById('v'));
    }

    public function testPreservesMathContent(): void
    {
        // katex-mathml has aria-hidden="true" but should be preserved
        $doc = $this->makeDoc(
            '<span id="m" class="katex-mathml" aria-hidden="true"><math><mrow>x^2</mrow></math></span>' .
            '<span id="v">Text</span>'
        );
        HiddenRemover::remove($doc);

        // Math element should be preserved (class contains "math")
        $this->assertNotNull($doc->getElementById('m'));
        $this->assertNotNull($doc->getElementById('v'));
    }

    public function testPreservesAriaHiddenFalse(): void
    {
        $doc = $this->makeDoc(
            '<div id="v" aria-hidden="false">Visible with aria-hidden=false</div>'
        );
        HiddenRemover::remove($doc);
        $this->assertNotNull($doc->getElementById('v'));
    }

    public function testDoesNotRemovePartialClassMatch(): void
    {
        // "hide-print" in partial selectors, but the CSS class "hidden-" prefix should only match token "hidden"
        $doc = $this->makeDoc('<div id="v" class="hide-for-print">Content</div>');
        HiddenRemover::remove($doc);
        // hide-for-print is not "hidden" or "invisible" exactly, so should be preserved by HiddenRemover
        // (it may be removed by SelectorRemover instead)
        $this->assertNotNull($doc->getElementById('v'));
    }
}
