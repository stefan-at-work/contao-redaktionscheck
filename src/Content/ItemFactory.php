<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Content;

use Contao\StringUtil;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use StefanAtWork\RedaktionscheckBundle\Element\ElementContent;
use StefanAtWork\RedaktionscheckBundle\Element\ElementReaders;
use StefanAtWork\RedaktionscheckBundle\Pdf\PdfInspector;

/**
 * Converts database records to items the checks can work with.
 */
class ItemFactory
{
    private readonly GithubFlavoredMarkdownConverter $markdown;

    public function __construct(
        private readonly HtmlParser $htmlParser,
        private readonly FileRepository $files,
        private readonly PaletteInspector $palettes,
        private readonly ElementReaders $elementReaders,
        private readonly PdfInspector $pdfs,
    ) {
        $this->markdown = new GithubFlavoredMarkdownConverter(['max_nesting_level' => 100]);
    }

    /**
     * @param array<string, mixed>      $row
     * @param array<string, mixed>|null $parent  The surrounding content element, if any
     * @param list<string>              $locales
     */
    public function fromContentElement(array $row, array|null $parent, array $locales, bool $published, string $sequence): Item
    {
        $type = (string) $row['type'];
        $item = new Item('tl_content', (int) $row['id'], $type, $this->label($row), $published, $sequence);

        // The headline of a section is rendered by the surrounding accordion
        if ('accordion' === ($parent['type'] ?? null)) {
            $this->addHeadline($item, $row['sectionHeadline'] ?? null);
        }

        if ($this->palettes->hasField($type, 'headline')) {
            $this->addHeadline($item, $row['headline'] ?? null);
        }

        if ($this->palettes->hasField($type, 'text')) {
            $item->addHtml($this->htmlParser->parse($row['text'] ?? null));
        }

        if ($this->palettes->hasField($type, 'addImage') && ($row['addImage'] ?? false)) {
            $this->addImage($item, $row, $locales);
        }

        match ($type) {
            'html' => $item->addHtml($this->htmlParser->parse($row['html'] ?? null)),
            'unfiltered_html' => $item->addHtml($this->htmlParser->parse($row['unfilteredHtml'] ?? null)),
            'markdown' => $this->addMarkdown($item, $row),
            'list' => $this->addFragments($item, StringUtil::deserialize($row['listitems'] ?? null, true)),
            'description_list' => $this->addFragments($item, array_merge(...array_map(array_values(...), array_filter(StringUtil::deserialize($row['data'] ?? null, true), is_array(...))))),
            'table' => $this->addTable($item, $row),
            'hyperlink' => $this->addHyperlink($item, $row, $locales),
            'image' => $this->addImage($item, $row, $locales),
            'gallery' => $this->addGallery($item, $row, $locales),
            'swiper', 'sliderStart' => $item->autoRotatingSlider = (float) ($row['sliderDelay'] ?? 0) > 0,
            'player' => $this->addPlayer($item, $row),
            'download' => $this->addPdfs($item, $this->files->findPdfs($row['singleSRC'] ?? null)),
            'downloads' => $this->addPdfs($item, $this->files->findPdfs($row['multiSRC'] ?? null)),
            'youtube', 'vimeo' => $this->addEmbed($item, $row, $type),
            default => null,
        };

        $this->elementReaders->read($row, new ElementContent($item, $this->htmlParser, $this->files, $this->pdfs, $locales));
        $this->addLinkedPdfs($item);

        return $item;
    }

    /**
     * Reads a news item, an event or a question.
     *
     * @param array<string, mixed> $row
     * @param list<string>         $locales
     */
    public function fromRecord(string $table, array $row, string $title, string|null $html, array $locales, bool $published): Item
    {
        // The teaser is not part of the detail page, so its headings are a separate sequence
        $item = new Item($table, (int) $row['id'], '', $title, $published, 'record');
        $item->addHtml($this->htmlParser->parse($html));

        if ($row['addImage'] ?? false) {
            $this->addImage($item, $row, $locales);
        }

        if ('' !== $linkText = Text::plain($row['linkText'] ?? null)) {
            $item->links[] = new Link($linkText, $table.'/'.$row['id']);
        }

        if ($row['addEnclosure'] ?? false) {
            $this->addPdfs($item, $this->files->findPdfs($row['enclosure'] ?? null));
        }

        $this->addLinkedPdfs($item);

        return $item;
    }

    /**
     * @param string $legend The label of the surrounding fieldset, if any
     */
    public function fromFormField(array $row, string $legend): Item
    {
        $type = (string) $row['type'];
        $name = Text::plain($row['name'] ?? null);
        $label = Text::plain($row['label'] ?? null);
        $placeholder = $this->palettes->hasField($type, 'placeholder', 'tl_form_field') ? Text::plain($row['placeholder'] ?? null) : '';

        $item = new Item('tl_form_field', (int) $row['id'], $type, $label ?: $placeholder ?: $name, !$row['invisible']);

        if ('explanation' === $type || 'html' === $type) {
            $item->addHtml($this->htmlParser->parse($row['explanation' === $type ? 'text' : 'html'] ?? null));
            $this->addLinkedPdfs($item);

            return $item;
        }

        // ALTCHA has a label of its own
        if ('altcha' === $type || !$this->palettes->hasField($type, 'label', 'tl_form_field') || str_starts_with($type, 'fieldset')) {
            return $item;
        }

        if ('radio' === $type || 'checkbox' === $type) {
            $this->addOptions($item, StringUtil::deserialize($row['options'] ?? null, true), $name, '' !== $label || '' !== $legend);

            return $item;
        }

        if ('' === $label) {
            $item->unlabelledFields[] = trim($name.('' === $placeholder ? '' : ' („'.$placeholder.'“)')) ?: $type;
        }

        if ('' === (string) ($row['autocomplete'] ?? '') && $this->palettes->hasField($type, 'autocomplete', 'tl_form_field')) {
            $value = AutocompleteGuesser::guess($type, (string) ($row['rgxp'] ?? ''), $name, $label ?: $placeholder);

            if (null !== $value) {
                $item->missingAutocomplete[] = ($label ?: $placeholder ?: $name).' → '.$value;
            }
        }

        return $item;
    }

    /**
     * Reads the message a form shows after it has been sent.
     */
    public function fromForm(array $row, string $title): Item
    {
        $item = new Item('tl_form', (int) $row['id'], '', $title, true, 'confirmation');
        $item->addHtml($this->htmlParser->parse($row['confirmation'] ?? null));
        $this->addLinkedPdfs($item);

        return $item;
    }

    private function label(array $row): string
    {
        if ('' !== $title = Text::plain($row['title'] ?? null)) {
            return $title;
        }

        $headline = StringUtil::deserialize($row['headline'] ?? null);

        return Text::excerpt(
            Text::plain(\is_array($headline) ? (string) ($headline['value'] ?? '') : (string) $headline)
                // Keep the words of different paragraphs apart
                ?: Text::plain(preg_replace('~<(?:br|/p|/h[1-6]|/li|/t[dh])\b~i', ' $0', (string) ($row['text'] ?? ''))),
            60,
        );
    }

    private function addHeadline(Item $item, mixed $headline): void
    {
        $headline = StringUtil::deserialize($headline);
        $value = \is_array($headline) ? (string) ($headline['value'] ?? '') : (string) $headline;

        // Contao does not render a headline without a value
        if ('' === $value) {
            return;
        }

        $level = \is_array($headline) ? (int) substr((string) ($headline['unit'] ?? 'h2'), 1) : 2;
        $item->headings[] = new Heading($level ?: 2, Text::plain($value));
    }

    private function addMarkdown(Item $item, array $row): void
    {
        $source = (string) ($row['code'] ?? '');

        if ('sourceFile' === ($row['markdownSource'] ?? null)) {
            $source = $this->files->read($row['singleSRC'] ?? null);
            $item->contentFile = $this->files->find($row['singleSRC'] ?? null)['path'] ?? '';
        }

        $item->addHtml($this->htmlParser->parse($this->markdown->convert(mb_scrub($source, 'UTF-8'))->getContent()));
    }

    /**
     * @param array<mixed> $fragments
     */
    private function addFragments(Item $item, array $fragments): void
    {
        foreach ($fragments as $fragment) {
            $item->addHtml($this->htmlParser->parse(\is_string($fragment) ? $fragment : null));
        }
    }

    private function addTable(Item $item, array $row): void
    {
        $rows = array_values(array_filter(StringUtil::deserialize($row['tableitems'] ?? null, true), is_array(...)));

        foreach ($rows as $cells) {
            $this->addFragments($item, $cells);
        }

        if (!($row['thead'] ?? false) && !($row['tleft'] ?? false) && \count($rows) > 1 && \count($rows[0]) > 1) {
            $item->tablesWithoutHeader[] = implode(' | ', array_map(static fn ($cell): string => Text::plain((string) $cell), $rows[0]));
        }
    }

    private function addHyperlink(Item $item, array $row, array $locales): void
    {
        $url = (string) ($row['url'] ?? '');

        if ($row['useImage'] ?? false) {
            $this->addImage($item, $row, $locales, $url);

            return;
        }

        // Contao shows the address if there is no link text
        $item->links[] = new Link(Text::plain($row['linkTitle'] ?? null) ?: Text::plain($url), $url);
    }

    private function addGallery(Item $item, array $row, array $locales): void
    {
        foreach ($this->files->findImages($row['multiSRC'] ?? null) as $file) {
            $meta = FileRepository::metadata($file['meta'], $locales);

            if (null === $meta && ($row['metaIgnore'] ?? false)) {
                continue;
            }

            $item->images[] = Image::fromFile($file['path'], '', (string) ($meta['alt'] ?? ''), ($row['fullsize'] ?? false) || '' !== (string) ($meta['link'] ?? ''), fileOnly: true);
        }
    }

    private function addImage(Item $item, array $row, array $locales, string $url = ''): void
    {
        $file = $this->files->find($row['singleSRC'] ?? null);

        if (!$file || 'file' !== $file['type']) {
            return;
        }

        $meta = FileRepository::metadata($file['meta'], $locales) ?? [];
        $alt = '';
        $url = $url ?: (string) ($meta['link'] ?? '');

        if ($row['overwriteMeta'] ?? false) {
            // Empty fields do not overwrite the metadata of the file
            $alt = (string) ($row['alt'] ?? '');
            $url = $url ?: (string) ($row['imageUrl'] ?? '');
            $item->addHtml($this->htmlParser->parse($row['caption'] ?? null));
        }

        $item->images[] = Image::fromFile($file['path'], $alt, (string) ($meta['alt'] ?? ''), '' !== $url || ($row['fullsize'] ?? false));
    }

    /**
     * @param list<string> $paths
     */
    private function addPdfs(Item $item, array $paths): void
    {
        foreach ($paths as $path) {
            if ($pdf = $this->pdfs->inspect($path)) {
                $item->pdfs[$path] = $pdf;
            }
        }
    }

    private function addLinkedPdfs(Item $item): void
    {
        foreach ($item->links as $link) {
            $path = $this->files->findLinkedPath($link->href);

            if (null !== $path && 'pdf' === strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
                $this->addPdfs($item, [$path]);
            }
        }
    }

    /**
     * @param array<mixed> $options
     */
    private function addOptions(Item $item, array $options, string $name, bool $hasGroupLabel): void
    {
        $count = 0;

        foreach ($options as $option) {
            if (!\is_array($option) || ($option['group'] ?? false)) {
                continue;
            }

            ++$count;

            if ('' === Text::plain((string) ($option['label'] ?? ''))) {
                $item->unlabelledFields[] = trim($name.' '.Text::plain((string) ($option['value'] ?? '')));
            } else {
                $item->label = $item->label === $name ? Text::excerpt(Text::plain((string) $option['label']), 60) : $item->label;
            }
        }

        if ($count > 1 && !$hasGroupLabel) {
            $item->unlabelledGroups[] = $name;
        }
    }

    private function addPlayer(Item $item, array $row): void
    {
        $options = StringUtil::deserialize($row['playerOptions'] ?? null, true);

        $item->videoWithoutCaptions = $this->files->containsVideo($row['playerSRC'] ?? null) && !StringUtil::deserialize($row['textTrackSRC'] ?? null, true);
        $item->autoplayWithSound = \in_array('player_autoplay', $options, true) && !\in_array('player_muted', $options, true);
    }

    private function addEmbed(Item $item, array $row, string $type): void
    {
        $options = StringUtil::deserialize($row[$type.'Options'] ?? null, true);

        // With a splash image the video starts after a click only
        $item->autoplayWithSound = !($row['splashImage'] ?? false)
            && \in_array($type.'_autoplay', $options, true)
            && !\in_array($type.'_mute', $options, true);

        // Contao 5.3 has no field for the title
        $item->embedWithoutTitle = '' === Text::plain($row['playerTitle'] ?? null) && $this->palettes->hasField($type, 'playerTitle');
    }
}
