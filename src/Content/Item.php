<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Content;

use StefanAtWork\RedaktionscheckBundle\Pdf\PdfInfo;

/**
 * A single record that an editor can open and correct.
 */
final class Item
{
    /** @var list<Heading> */
    public array $headings = [];

    /** @var list<Link> */
    public array $links = [];

    /** @var list<Image> */
    public array $images = [];

    /** @var list<string> */
    public array $tablesWithoutHeader = [];

    /** @var list<string> */
    public array $fakeHeadings = [];

    /** @var list<string> */
    public array $fakeLists = [];

    /** @var list<string> */
    public array $lowContrast = [];

    /** @var list<string> */
    public array $smallText = [];

    /** @var array<string, PdfInfo> PDF files that can be opened here, by path */
    public array $pdfs = [];

    /** @var array<string, string> Texts that are part of an image, by path */
    public array $imageTexts = [];

    /** @var list<string> Form fields or options without a label */
    public array $unlabelledFields = [];

    /** @var list<string> Radio buttons or checkboxes without a common label */
    public array $unlabelledGroups = [];

    /** @var list<string> Form fields for personal data without the matching autocomplete value */
    public array $missingAutocomplete = [];

    public bool $videoWithoutCaptions = false;

    public bool $autoplayWithSound = false;

    public bool $autoRotatingSlider = false;

    public bool $embedWithoutTitle = false;

    /** The path of the file that contains the text, if it is not stored in the record */
    public string $contentFile = '';

    /** @var array<int, string> The titles of other pages with the same title, by ID */
    public array $sameTitleAs = [];

    /**
     * @param string $type     Content element type, empty for other records
     * @param string $sequence Items with the same sequence are read one after another
     */
    public function __construct(
        public readonly string $table,
        public readonly int $id,
        public readonly string $type = '',
        public string $label = '',
        public readonly bool $published = true,
        public readonly string $sequence = 'main',
    ) {
    }

    public function addHtml(ParsedHtml $html): void
    {
        array_push($this->headings, ...$html->headings);
        array_push($this->links, ...$html->links);
        array_push($this->images, ...$html->images);
        array_push($this->tablesWithoutHeader, ...$html->tablesWithoutHeader);
        array_push($this->fakeHeadings, ...$html->fakeHeadings);
        array_push($this->fakeLists, ...$html->fakeLists);
        array_push($this->lowContrast, ...$html->lowContrast);
        array_push($this->smallText, ...$html->smallText);
    }
}
