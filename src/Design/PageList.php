<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Design;

use Contao\CalendarEventsModel;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Contao\FaqModel;
use Contao\NewsModel;
use Contao\PageModel;
use Doctrine\DBAL\Connection;
use StefanAtWork\RedaktionscheckBundle\Content\Text;
use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Selects the pages that are measured. Problems of the theme repeat on every page, so
 * a selection that covers all layouts is enough.
 */
class PageList
{
    /** Tables with detail pages: parent table and model */
    private const DETAILS = [
        'tl_news' => ['tl_news_archive', NewsModel::class],
        'tl_calendar_events' => ['tl_calendar', CalendarEventsModel::class],
        'tl_faq' => ['tl_faq_category', FaqModel::class],
    ];

    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly Connection $connection,
        private readonly ContentUrlGenerator $urlGenerator,
        private readonly int $limit,
    ) {
    }

    /**
     * @return array{total: int, pages: list<array{title: string, url: string}>}
     */
    public function select(): array
    {
        $this->framework->initialize();

        $layouts = $this->groupByLayout();
        $pages = $this->findDetailPages();
        $count = array_sum(array_map(count(...), $layouts));
        $total = $count + \count($pages);

        // Take one page of each layout in turn, so that every layout is included
        for ($i = 0; $i < $count && \count($pages) < $this->limit; ++$i) {
            foreach ($layouts as $rows) {
                if (isset($rows[$i]) && \count($pages) < $this->limit) {
                    $pages[] = $this->createEntry(PageModel::class, $rows[$i]['id'], $rows[$i]['title']);
                }
            }
        }

        return ['total' => $total, 'pages' => array_values(array_filter($pages))];
    }

    /**
     * @return array<int, list<array{id: int, title: string}>>
     */
    private function groupByLayout(): array
    {
        $pages = [];

        foreach ($this->connection->iterateAssociative('SELECT id, pid, type, title, published, start, stop, protected, includeLayout, layout, subpageLayout, requireItem FROM tl_page ORDER BY pid, sorting') as $row) {
            $pages[(int) $row['id']] = $row;
        }

        $layouts = [];

        foreach ($pages as $id => $page) {
            if ('regular' !== $page['type'] || $page['requireItem'] || !$this->isPublished($page)) {
                continue;
            }

            $layout = $page['includeLayout'] ? (int) $page['layout'] : 0;
            $parent = $page;

            for ($i = 0; $i < 100 && $parent; ++$i) {
                if ($parent['protected'] || ('root' === $parent['type'] && !$this->isPublished($parent))) {
                    continue 2;
                }

                if ('root' === $parent['type']) {
                    break;
                }

                $parent = $pages[(int) $parent['pid']] ?? null;

                if (!$layout && $parent && $parent['includeLayout']) {
                    $layout = (int) $parent['subpageLayout'] ?: (int) $parent['layout'];
                }
            }

            $layouts[$layout][] = ['id' => $id, 'title' => Text::plain($page['title'])];
        }

        return $layouts;
    }

    /**
     * Adds one detail page of each news archive, calendar and FAQ category.
     *
     * @return list<array{title: string, url: string}|null>
     */
    private function findDetailPages(): array
    {
        $pages = [];

        foreach (self::DETAILS as $table => [$parentTable, $model]) {
            if (!class_exists($model) || !$this->connection->createSchemaManager()->tablesExist([$table, $parentTable])) {
                continue;
            }

            $protected = 'tl_faq' === $table ? '' : ' AND p.protected = 0';
            $source = 'tl_faq' === $table ? '' : " AND t.source = 'default'";

            $rows = $this->connection->fetchAllAssociative("SELECT MAX(t.id) AS id, p.title FROM $table t JOIN $parentTable p ON p.id = t.pid WHERE t.published = 1 AND p.jumpTo > 0$protected$source GROUP BY p.id, p.title ORDER BY p.id LIMIT 10");

            foreach ($rows as $row) {
                $pages[] = $this->createEntry($model, (int) $row['id'], Text::plain($row['title']));
            }
        }

        return $pages;
    }

    /**
     * @param class-string $model
     *
     * @return array{title: string, url: string}|null
     */
    private function createEntry(string $model, int $id, string $title): array|null
    {
        if (!$content = $this->framework->getAdapter($model)->findById($id)) {
            return null;
        }

        try {
            return ['title' => $title, 'url' => $this->urlGenerator->generate($content, [], UrlGeneratorInterface::ABSOLUTE_URL)];
        } catch (ExceptionInterface) {
            return null;
        }
    }

    private function isPublished(array $row): bool
    {
        $now = time();

        return $row['published']
            && ('' === (string) $row['start'] || (int) $row['start'] <= $now)
            && ('' === (string) $row['stop'] || (int) $row['stop'] > $now);
    }
}
