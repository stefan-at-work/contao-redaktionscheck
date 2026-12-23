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
    private const MAX_DETAILS = 10;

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

        $rows = $this->loadPages();
        $layouts = $this->groupByLayout($rows);
        $pages = $this->findDetailPages($rows);
        $count = array_sum(array_map(count(...), $layouts));
        $total = $count + \count($pages);

        // Take one page of each layout in turn, so that every layout is included
        for ($i = 0; $i < $count && \count($pages) < $this->limit; ++$i) {
            foreach ($layouts as $entries) {
                if (isset($entries[$i]) && \count($pages) < $this->limit) {
                    $pages[] = $this->createEntry(PageModel::class, $entries[$i]['id'], $entries[$i]['title']);
                }
            }
        }

        return ['total' => $total, 'pages' => array_values(array_filter($pages))];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadPages(): array
    {
        $pages = [];

        foreach ($this->connection->iterateAssociative('SELECT id, pid, type, title, published, start, stop, protected, includeLayout, layout, subpageLayout, requireItem FROM tl_page ORDER BY pid, sorting') as $row) {
            $pages[(int) $row['id']] = $row;
        }

        return $pages;
    }

    /**
     * Whether everybody can open the page.
     *
     * @param array<int, array<string, mixed>> $pages
     */
    private function isPublic(int $id, array $pages): bool
    {
        if (!isset($pages[$id]) || !$this->isPublished($pages[$id])) {
            return false;
        }

        foreach ($this->trail($id, $pages) as $page) {
            if ($page['protected'] || 'root' === $page['type'] && !$this->isPublished($page)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, array<string, mixed>> $pages
     *
     * @return array<int, array<string, mixed>> The page and its parents up to the root page
     */
    private function trail(int $id, array $pages): array
    {
        $trail = [];

        while (isset($pages[$id]) && !isset($trail[$id])) {
            $trail[$id] = $pages[$id];

            if ('root' === $pages[$id]['type']) {
                break;
            }

            $id = (int) $pages[$id]['pid'];
        }

        return $trail;
    }

    /**
     * @param array<int, array<string, mixed>> $pages
     *
     * @return array<int, list<array{id: int, title: string}>>
     */
    private function groupByLayout(array $pages): array
    {
        $layouts = [];

        foreach ($pages as $id => $page) {
            if ('regular' !== $page['type'] || $page['requireItem'] || !$this->isPublic($id, $pages)) {
                continue;
            }

            $layout = $page['includeLayout'] ? (int) $page['layout'] : 0;

            foreach (\array_slice($this->trail($id, $pages), 1) as $parent) {
                if (!$layout && $parent['includeLayout']) {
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
     * @param array<int, array<string, mixed>> $allPages
     *
     * @return list<array{title: string, url: string}|null>
     */
    private function findDetailPages(array $allPages): array
    {
        $now = time();
        $pages = [];

        foreach (self::DETAILS as $table => [$parentTable, $model]) {
            if (!class_exists($model) || !$this->connection->createSchemaManager()->tablesExist([$table, $parentTable])) {
                continue;
            }

            $protected = 'tl_faq' === $table ? '' : ' AND p.protected = 0';
            $visible = 'tl_faq' === $table ? '' : " AND t.source = 'default' AND (t.start = '' OR t.start <= $now) AND (t.stop = '' OR t.stop > $now)";

            $rows = $this->connection->fetchAllAssociative("SELECT MAX(t.id) AS id, p.title, p.jumpTo FROM $table t JOIN $parentTable p ON p.id = t.pid WHERE t.published = 1 AND p.jumpTo > 0$protected$visible GROUP BY p.id, p.title, p.jumpTo ORDER BY p.id");

            // The page that shows the details can be protected although the archive is not
            $rows = array_filter($rows, fn (array $row): bool => $this->isPublic((int) $row['jumpTo'], $allPages));

            foreach (\array_slice($rows, 0, self::MAX_DETAILS) as $row) {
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
