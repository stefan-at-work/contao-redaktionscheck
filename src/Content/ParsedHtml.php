<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Content;

final class ParsedHtml
{
    /** @var list<Heading> */
    public array $headings = [];

    /** @var list<Link> */
    public array $links = [];

    /** @var list<Image> */
    public array $images = [];

    /** @var list<string> Excerpts of data tables without header cells */
    public array $tablesWithoutHeader = [];

    /** @var list<string> Paragraphs that look like headings */
    public array $fakeHeadings = [];

    /** @var list<string> First lines of lists that are typed by hand */
    public array $fakeLists = [];

    /** @var list<string> Texts whose colour is too similar to the background */
    public array $lowContrast = [];

    /** @var list<string> Texts with a very small font size */
    public array $smallText = [];
}
