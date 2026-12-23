<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Content;

use Contao\CoreBundle\DataContainer\VirtualFieldsHandler;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Util\LocaleUtil;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DatabaseException;
use Psr\Log\LoggerInterface;
use StefanAtWork\RedaktionscheckBundle\Element\ElementReaders;
use StefanAtWork\RedaktionscheckBundle\Pdf\PdfInspector;

/**
 * Reads all contents of the installation.
 */
class SubjectCollector
{
    private const CONTENT_FIELDS = [
        'id', 'pid', 'ptable', 'type', 'title', 'headline', 'sectionHeadline', 'text', 'addImage', 'overwriteMeta', 'singleSRC',
        'alt', 'imageUrl', 'fullsize', 'caption', 'html', 'unfilteredHtml', 'listitems', 'tableitems', 'thead', 'tleft', 'data',
        'markdownSource', 'code', 'url', 'linkTitle', 'useImage', 'multiSRC', 'metaIgnore', 'playerSRC', 'textTrackSRC',
        'playerOptions', 'playerTitle', 'youtubeOptions', 'vimeoOptions', 'splashImage', 'sliderDelay', 'invisible', 'start', 'stop',
        'jsonData',
    ];

    /** These pages do not show their articles. */
    private const PAGES_WITHOUT_CONTENT = ['root', 'forward', 'redirect', 'logout'];

    /** @var array<int, array<string, mixed>> */
    private array $pages = [];

    /** @var array<string, array<int, list<array<string, mixed>>>> */
    private array $elements = [];

    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly Connection $connection,
        private readonly ItemFactory $itemFactory,
        private readonly FileRepository $files,
        private readonly ElementReaders $elementReaders,
        private readonly PdfInspector $pdfs,
        private readonly VirtualFieldsHandler|null $virtualFields = null,
        private readonly LoggerInterface|null $logger = null,
    ) {
    }

    /**
     * @return iterable<Subject>
     */
    public function collect(): iterable
    {
        $this->framework->initialize();
        $this->files->reset();
        $this->pdfs->reset();
        $this->loadPages();
        $this->loadElements();

        try {
            yield from $this->collectPages();
            yield from $this->collectChildren(Area::News, 'tl_news', 'tl_news_archive', 'headline', 'teaser');
            yield from $this->collectChildren(Area::Event, 'tl_calendar_events', 'tl_calendar', 'title', 'teaser');
            yield from $this->collectChildren(Area::Faq, 'tl_faq', 'tl_faq_category', 'question', 'answer');
            yield from $this->collectForms();
        } finally {
            $this->pages = [];
            $this->elements = [];
        }
    }

    /**
     * @return iterable<Subject>
     */
    private function collectPages(): iterable
    {
        $articles = [];

        foreach ($this->connection->fetchAllAssociative('SELECT id, pid, title, inColumn, published, start, stop FROM tl_article ORDER BY pid, inColumn, sorting') as $article) {
            $articles[(int) $article['pid']][] = $article;
        }

        $titles = $this->groupTitles();

        foreach ($this->pages as $id => $page) {
            $title = Text::plain($page['title']);
            $visible = $page['visible'] && !\in_array($page['type'], self::PAGES_WITHOUT_CONTENT, true);
            $subject = new Subject(Area::Article, $id, $id, $title, $this->rootTitle($page), $visible);

            $twins = array_diff_key($titles[$this->titleKey($page)] ?? [], [$id => true]);

            if ($visible && $twins) {
                $item = new Item('tl_page', $id, '', $title, true, 'page');
                $item->sameTitleAs = $twins;
                $subject->items[] = $item;
            }

            foreach ($articles[$id] ?? [] as $article) {
                $this->addElements(
                    $subject,
                    'tl_article',
                    (int) $article['id'],
                    $this->locales($page),
                    $visible && $article['published'] && $this->isInTime($article),
                    $article['inColumn'],
                );
            }

            if ($subject->items || $subject->skipped) {
                yield $subject;
            }
        }
    }

    /**
     * @return iterable<Subject>
     */
    private function collectChildren(Area $area, string $table, string $parentTable, string $titleField, string $htmlField): iterable
    {
        // The bundle is optional
        if (!$this->connection->createSchemaManager()->tablesExist([$table, $parentTable])) {
            return;
        }

        $parents = [];

        foreach ($this->connection->fetchAllAssociative("SELECT id, title, jumpTo FROM $parentTable") as $parent) {
            $parents[(int) $parent['id']] = $parent;
        }

        foreach ($this->connection->iterateAssociative("SELECT * FROM $table ORDER BY pid, id") as $row) {
            if (!$parent = $parents[(int) $row['pid']] ?? null) {
                continue;
            }

            $id = (int) $row['id'];
            $title = Text::plain($row[$titleField]);
            $published = $row['published'] && $this->isInTime($row);
            $locales = $this->locales($this->pages[(int) $parent['jumpTo']] ?? null);

            $subject = new Subject($area, $id, (int) $row['pid'], $title, Text::plain($parent['title']), $published);
            $this->addItem($subject, $table, $id, fn (): Item => $this->itemFactory->fromRecord($table, $row, $title, $row[$htmlField], $locales, $published));

            // News and events that redirect to another page do not show their own content
            if ('default' === ($row['source'] ?? 'default')) {
                $this->addElements($subject, $table, $id, $locales, $published, 'main');
            }

            yield $subject;
        }
    }

    /**
     * Forms have no publication status and can be used on several pages, so they are
     * listed on their own.
     *
     * @return iterable<Subject>
     */
    private function collectForms(): iterable
    {
        $fields = [];

        foreach ($this->connection->iterateAssociative('SELECT * FROM tl_form_field ORDER BY pid, sorting, id') as $row) {
            $fields[(int) $row['pid']][] = $row;
        }

        foreach ($this->connection->iterateAssociative('SELECT * FROM tl_form ORDER BY title, id') as $form) {
            $id = (int) $form['id'];
            $title = Text::plain($form['title']);
            $subject = new Subject(Area::Form, $id, $id, $title, '', true);
            $legends = [];

            foreach ($fields[$id] ?? [] as $row) {
                if ('fieldsetStart' === $row['type']) {
                    $legends[] = Text::plain($row['label']);
                } elseif ('fieldsetStop' === $row['type']) {
                    array_pop($legends);
                }

                $this->addItem($subject, 'tl_form_field', (int) $row['id'], fn (): Item => $this->itemFactory->fromFormField($row, end($legends) ?: ''));
            }

            $this->addItem($subject, 'tl_form', $id, fn (): Item => $this->itemFactory->fromForm($form, $title));

            yield $subject;
        }
    }

    /**
     * @param list<string>              $locales
     * @param array<string, mixed>|null $parent
     */
    private function addElements(Subject $subject, string $ptable, int $pid, array $locales, bool $published, string $sequence, array|null $parent = null): void
    {
        foreach ($this->elements[$ptable][$pid] ?? [] as $row) {
            $visible = $published && !$row['invisible'] && $this->isInTime($row);
            $this->addItem($subject, 'tl_content', (int) $row['id'], fn (): Item => $this->itemFactory->fromContentElement($row, $parent, $locales, $visible, $sequence));

            $this->addElements($subject, 'tl_content', (int) $row['id'], $locales, $visible, $sequence, $row);
        }
    }

    /**
     * A single record with unexpected contents must not stop the scan.
     *
     * @param \Closure(): Item $create
     */
    private function addItem(Subject $subject, string $table, int $id, \Closure $create): void
    {
        try {
            $subject->items[] = $create();
        } catch (DatabaseException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            ++$subject->skipped;
            $this->logger?->error(\sprintf('Redaktionscheck: The record %s.id=%d cannot be checked: %s', $table, $id, Text::excerpt($exception->getMessage(), 200)), ['exception' => $exception]);
        }
    }

    private function loadPages(): void
    {
        $this->pages = [];

        foreach ($this->connection->fetchAllAssociative('SELECT id, pid, type, title, pageTitle, language, fallback, dns, published, start, stop FROM tl_page ORDER BY pid, sorting') as $page) {
            $this->pages[(int) $page['id']] = $page;
        }

        $fallbackLanguages = [];

        foreach ($this->pages as $page) {
            if ('root' === $page['type'] && $page['fallback']) {
                $fallbackLanguages[$page['dns']] = $page['language'];
            }
        }

        foreach ($this->pages as $id => $page) {
            $rootId = $this->findRootId($id);
            $root = $this->pages[$rootId];

            $this->pages[$id]['rootId'] = $rootId;
            $this->pages[$id]['rootLanguage'] = $root['language'];
            $this->pages[$id]['fallbackLanguage'] = $fallbackLanguages[$root['dns']] ?? '';
            $this->pages[$id]['visible'] = $page['published'] && $this->isInTime($page) && $root['published'] && $this->isInTime($root);
        }
    }

    private function findRootId(int $id): int
    {
        $seen = [];

        while ('root' !== $this->pages[$id]['type'] && isset($this->pages[(int) $this->pages[$id]['pid']]) && !isset($seen[$id])) {
            $seen[$id] = true;
            $id = (int) $this->pages[$id]['pid'];
        }

        return $id;
    }

    private function loadElements(): void
    {
        $this->elements = [];

        $columns = array_map(static fn (array $column): string => $column['Field'], $this->connection->fetchAllAssociative('SHOW COLUMNS FROM tl_content'));
        $columns = array_map($this->connection->quoteIdentifier(...), array_values(array_intersect($columns, [...self::CONTENT_FIELDS, ...$this->elementReaders->getColumns()])));

        foreach ($this->connection->iterateAssociative('SELECT '.implode(', ', $columns)." FROM tl_content WHERE ptable IN ('', 'tl_article', 'tl_news', 'tl_calendar_events', 'tl_content') ORDER BY sorting, id") as $row) {
            // Contao 6 stores the player settings as JSON, Contao 5.3 has no virtual fields
            $row = $this->virtualFields?->expandFields($row, 'tl_content') ?? $row;

            $this->elements[$row['ptable'] ?: 'tl_article'][(int) $row['pid']][] = $row;
        }
    }

    /**
     * Groups the visible pages of each website by title.
     *
     * @return array<string, array<int, string>>
     */
    private function groupTitles(): array
    {
        $titles = [];

        foreach ($this->pages as $id => $page) {
            if ('regular' === $page['type'] && $page['visible']) {
                $titles[$this->titleKey($page)][$id] = Text::plain($page['title']);
            }
        }

        return $titles;
    }

    private function titleKey(array $page): string
    {
        return $page['type'].'|'.$page['rootId'].'|'.mb_strtolower(Text::plain($page['pageTitle']) ?: Text::plain($page['title']));
    }

    private function rootTitle(array $page): string
    {
        return Text::plain($this->pages[$page['rootId']]['title']);
    }

    /**
     * @return list<string>
     */
    private function locales(array|null $page): array
    {
        if (!$page) {
            // Without a target page the language is unknown, so use the first website
            $page = array_values(array_filter($this->pages, static fn (array $page): bool => 'root' === $page['type']))[0] ?? null;
        }

        if (!$page) {
            return [];
        }

        return array_values(array_unique(array_map(LocaleUtil::formatAsLocale(...), array_filter([$page['rootLanguage'], $page['fallbackLanguage']]))));
    }

    private function isInTime(array $row): bool
    {
        $now = time();

        return ('' === (string) ($row['start'] ?? '') || (int) $row['start'] <= $now)
            && ('' === (string) ($row['stop'] ?? '') || (int) $row['stop'] > $now);
    }
}
