<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Element;

use StefanAtWork\RedaktionscheckBundle\Content\FileRepository;
use StefanAtWork\RedaktionscheckBundle\Content\Heading;
use StefanAtWork\RedaktionscheckBundle\Content\HtmlParser;
use StefanAtWork\RedaktionscheckBundle\Content\Image;
use StefanAtWork\RedaktionscheckBundle\Content\Item;
use StefanAtWork\RedaktionscheckBundle\Content\Link;
use StefanAtWork\RedaktionscheckBundle\Content\Text;
use StefanAtWork\RedaktionscheckBundle\Pdf\PdfInspector;

/**
 * Collects what an element shows. Add the contents in the order of the page.
 *
 * All texts may contain encoded entities, as Contao stores them.
 */
final class ElementContent
{
    /**
     * @param list<string> $locales
     */
    public function __construct(
        private readonly Item $item,
        private readonly HtmlParser $htmlParser,
        private readonly FileRepository $files,
        private readonly PdfInspector $pdfs,
        private readonly array $locales,
    ) {
    }

    public function addHeading(int $level, string $text): void
    {
        if ($level < 1 || $level > 6) {
            throw new \InvalidArgumentException(\sprintf('Invalid heading level %d.', $level));
        }

        // Contao does not render a headline without a value
        if ('' !== $text) {
            $this->item->headings[] = new Heading($level, Text::plain($text));
        }
    }

    /**
     * Adds the content of a rich text editor. Headings, links, images, tables and lists
     * inside of it are found automatically.
     */
    public function addHtml(string $html): void
    {
        $this->item->addHtml($this->htmlParser->parse($html));
    }

    /**
     * Adds a link with a visible text.
     */
    public function addLink(string $url, string $text): void
    {
        $this->item->links[] = new Link(Text::plain($text), $url);
    }

    /**
     * Adds the images of a file selection. Leave out background images.
     *
     * If they have no alternative text, this is reported for review and not as an error,
     * because the template may set the alternative text or hide the image from screen readers.
     *
     * @param mixed  $files One or more UUIDs, as an array or serialized
     * @param string $alt   The text from the element. If it is empty, the metadata of the file is used.
     */
    public function addImages(mixed $files, string $alt = ''): void
    {
        $images = $this->files->findImages($files);

        foreach ($images as $file) {
            $this->item->images[] = Image::fromFile(
                $file['path'],
                $alt,
                (string) (FileRepository::metadata($file['meta'], $this->locales)['alt'] ?? ''),
                certain: false,
                // An alternative text of the element cannot describe different images
                fileOnly: \count($images) > 1,
            );
        }
    }

    /**
     * Adds the files of a download. Only PDF files are checked. PDF files that are linked
     * with addLink() or in HTML are found automatically.
     *
     * @param mixed $files One or more UUIDs, as an array or serialized
     */
    public function addDownloads(mixed $files): void
    {
        foreach ($this->files->findPdfs($files) as $path) {
            if ($pdf = $this->pdfs->inspect($path)) {
                $this->item->pdfs[$path] = $pdf;
            }
        }
    }

    /**
     * Sets the text that helps editors to recognise the element, unless it already has one.
     */
    public function setLabel(string $text): void
    {
        $this->item->label = $this->item->label ?: Text::excerpt(Text::plain($text), 60);
    }
}
