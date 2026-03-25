<?php

declare(strict_types=1);

namespace Defuddle\Tests;

use Defuddle\Metadata\SchemaOrgExtractor;
use PHPUnit\Framework\TestCase;

class SchemaOrgExtractorTest extends TestCase
{
    private function makeDoc(string $head): \DOMDocument
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?><html><head>' . $head . '</head><body></body></html>');
        libxml_clear_errors();
        return $doc;
    }

    public function testExtractsArticleJsonLd(): void
    {
        $json = json_encode([
            '@context' => 'https://schema.org',
            '@type'    => 'Article',
            'headline' => 'Test Article Title',
            'author'   => ['@type' => 'Person', 'name' => 'John Doe'],
            'datePublished' => '2025-01-15T10:00:00Z',
        ]);
        $doc = $this->makeDoc('<script type="application/ld+json">' . $json . '</script>');

        $data = SchemaOrgExtractor::extract($doc);
        $this->assertNotNull($data);
        $this->assertIsArray($data);

        $article = $data[0];
        $this->assertEquals('Article', $article['@type']);
        $this->assertEquals('Test Article Title', $article['headline']);
        $this->assertEquals('John Doe', $article['author']['name']);
    }

    public function testFlattensGraphArray(): void
    {
        $json = json_encode([
            '@context' => 'https://schema.org',
            '@graph'   => [
                ['@type' => 'WebPage', 'name' => 'A Page'],
                ['@type' => 'Article', 'headline' => 'Article Title'],
            ],
        ]);
        $doc = $this->makeDoc('<script type="application/ld+json">' . $json . '</script>');

        $data = SchemaOrgExtractor::extract($doc);
        $this->assertNotNull($data);
        $this->assertCount(2, $data);

        $types = array_column($data, '@type');
        $this->assertContains('WebPage', $types);
        $this->assertContains('Article', $types);
    }

    public function testStripsBlockComments(): void
    {
        $jsonWithComment = '{ /* This is a comment */ "@type": "Article", "headline": "Commented Title" }';
        $doc = $this->makeDoc('<script type="application/ld+json">' . $jsonWithComment . '</script>');

        $data = SchemaOrgExtractor::extract($doc);
        $this->assertNotNull($data);
        $this->assertEquals('Commented Title', $data[0]['headline']);
    }

    public function testStripsLineComments(): void
    {
        $jsonWithComment = "{\n// line comment\n\"@type\": \"Article\",\n\"headline\": \"Line Comment Title\"\n}";
        $doc = $this->makeDoc('<script type="application/ld+json">' . $jsonWithComment . '</script>');

        $data = SchemaOrgExtractor::extract($doc);
        $this->assertNotNull($data);
        $this->assertEquals('Line Comment Title', $data[0]['headline']);
    }

    public function testHandlesCdataWrapper(): void
    {
        $cdataJson = '//<![CDATA[' . "\n" . '{"@type":"Article","headline":"CDATA Title"}' . "\n" . '//]]>';
        $doc = $this->makeDoc('<script type="application/ld+json">' . $cdataJson . '</script>');

        $data = SchemaOrgExtractor::extract($doc);
        $this->assertNotNull($data);
        $this->assertEquals('CDATA Title', $data[0]['headline']);
    }

    public function testReturnsNullForNoScript(): void
    {
        $doc = $this->makeDoc('<meta name="title" content="No Schema">');
        $data = SchemaOrgExtractor::extract($doc);
        $this->assertNull($data);
    }

    public function testReturnsNullForInvalidJson(): void
    {
        $doc = $this->makeDoc('<script type="application/ld+json">not json at all</script>');
        $data = SchemaOrgExtractor::extract($doc);
        $this->assertNull($data);
    }

    public function testDecodesHtmlEntities(): void
    {
        $json = json_encode([
            '@type'    => 'Article',
            'headline' => 'Title with &amp; ampersand',
        ]);
        $doc = $this->makeDoc('<script type="application/ld+json">' . $json . '</script>');

        $data = SchemaOrgExtractor::extract($doc);
        $this->assertNotNull($data);
        $this->assertEquals('Title with & ampersand', $data[0]['headline']);
    }

    public function testGetPropertyDotNotation(): void
    {
        $data = [
            'author' => ['name' => 'Jane Smith'],
            'publisher' => ['name' => 'Example Media'],
        ];

        $this->assertEquals('Jane Smith', SchemaOrgExtractor::getProperty($data, 'author.name'));
        $this->assertEquals('Example Media', SchemaOrgExtractor::getProperty($data, 'publisher.name'));
        $this->assertNull(SchemaOrgExtractor::getProperty($data, 'author.email'));
    }

    public function testFindByType(): void
    {
        $items = [
            ['@type' => 'WebPage', 'name' => 'Page'],
            ['@type' => 'Article', 'headline' => 'Found It'],
        ];

        $article = SchemaOrgExtractor::findByType($items, 'Article');
        $this->assertNotNull($article);
        $this->assertEquals('Found It', $article['headline']);

        $notFound = SchemaOrgExtractor::findByType($items, 'Person');
        $this->assertNull($notFound);
    }
}
