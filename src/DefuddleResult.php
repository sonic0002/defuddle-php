<?php

declare(strict_types=1);

namespace Defuddle;

class DefuddleResult
{
    /** @var string Cleaned HTML of the main article content */
    public $content = '';

    /** @var string Article title (site name stripped) */
    public $title = '';

    /** @var string Article description or excerpt */
    public $description = '';

    /** @var string Author name(s) */
    public $author = '';

    /** @var string Publication date in ISO 8601 format */
    public $published = '';

    /** @var string Site or publication name */
    public $site = '';

    /** @var string Domain name (www. stripped) */
    public $domain = '';

    /** @var string URL to site favicon */
    public $favicon = '';

    /** @var string URL to article lead image */
    public $image = '';

    /** @var string Content language (e.g. "en", "en-US") */
    public $language = '';

    /** @var int Approximate word count of extracted content */
    public $wordCount = 0;

    /** @var float Parse time in milliseconds */
    public $parseTime = 0.0;

    /** @var array|null Parsed Schema.org JSON-LD data */
    public $schemaOrgData = null;

    /** @var array All <meta> tags as [['name'=>?, 'property'=>?, 'content'=>?], ...] */
    public $metaTags = [];

    /** @var array|null Debug information (only populated when debug=true) */
    public $debug = null;

    /**
     * Convert result to associative array.
     *
     * @return array
     */
    public function toArray(): array
    {
        return [
            'content'       => $this->content,
            'title'         => $this->title,
            'description'   => $this->description,
            'author'        => $this->author,
            'published'     => $this->published,
            'site'          => $this->site,
            'domain'        => $this->domain,
            'favicon'       => $this->favicon,
            'image'         => $this->image,
            'language'      => $this->language,
            'wordCount'     => $this->wordCount,
            'parseTime'     => $this->parseTime,
            'schemaOrgData' => $this->schemaOrgData,
            'metaTags'      => $this->metaTags,
        ];
    }
}
