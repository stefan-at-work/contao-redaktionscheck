<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Tests\Scan;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StefanAtWork\RedaktionscheckBundle\Scan\FindingAccess;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class FindingAccessTest extends TestCase
{
    /**
     * @param list<string> $granted
     */
    #[DataProvider('permissions')]
    public function testFilter(string $area, string $table, array $granted, bool $expected): void
    {
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static fn (string $attribute, mixed $subject): bool => \in_array($attribute.' '.$subject, $granted, true));

        $findings = [['area' => $area, 'itemTable' => $table, 'parentId' => 5, 'sourceFiles' => '[]', 'relatedPages' => '[]']];

        $this->assertSame($expected ? $findings : [], (new FindingAccess($checker))->filter($findings));
    }

    /**
     * @param array<int, string> $pages
     */
    #[DataProvider('duplicateTitles')]
    public function testHidesOtherPagesOutsideOfThePageMounts(array $pages, string $expected, int $hidden): void
    {
        $finding = $this->filterWithMounts(['relatedPages' => json_encode($pages)])[0];

        $this->assertSame([$expected, $hidden], [$finding['excerpt'], $finding['hiddenPages']]);
    }

    public static function duplicateTitles(): iterable
    {
        yield 'visible' => [[6 => 'Kontakt'], 'Kontakt (ID 6)', 0];
        yield 'hidden' => [[7 => 'Kontakt'], '', 1];
        yield 'both' => [[7 => 'A, B', 6 => 'Kontakt', 8 => 'C'], 'Kontakt (ID 6)', 2];
        yield 'title that looks like an ID' => [[7 => 'Geheim (ID 6), Intern'], '', 1];
        yield 'visible title that looks like an ID' => [[6 => 'Geheim (ID 7), Intern'], 'Geheim (ID 7), Intern (ID 6)', 0];
    }

    /**
     * @param list<string> $files
     */
    #[DataProvider('sourceFiles')]
    public function testHidesFindingsAboutFilesOutsideOfTheFileMounts(array $files, bool $expected): void
    {
        $this->assertCount((int) $expected, $this->filterWithMounts(['sourceFiles' => json_encode($files)]));
    }

    public static function sourceFiles(): iterable
    {
        yield 'none' => [[], true];
        yield 'visible' => [['files/a.pdf'], true];
        yield 'hidden' => [['files/geheim.pdf'], false];
        yield 'one of them is hidden' => [['files/a.pdf', 'files/geheim.pdf'], false];
    }

    public function testHidesFindingsOfOlderVersions(): void
    {
        $this->assertCount(1, $this->filterWithMounts([]));
        $this->assertSame([], $this->filterWithMounts(['sourceFiles' => null]));
        $this->assertSame([], $this->filterWithMounts(['relatedPages' => null]));
    }

    private function filterWithMounts(array $finding): array
    {
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static fn (string $attribute, mixed $subject): bool => match ($attribute) {
            'contao_user.pagemounts' => \in_array($subject, [5, 6], true),
            'contao_user.filemounts' => 'files/a.pdf' === $subject,
            default => true,
        });

        return (new FindingAccess($checker))->filter([['area' => 'article', 'itemTable' => 'tl_page', 'parentId' => 5, 'excerpt' => '', 'sourceFiles' => '[]', 'relatedPages' => '[]', ...$finding]]);
    }

    public static function permissions(): iterable
    {
        $article = ['contao_user.modules article', 'contao_user.can_edit_articles 5', 'contao_user.pagemounts 5'];

        yield 'article' => ['article', 'tl_content', $article, true];
        yield 'article without module' => ['article', 'tl_content', \array_slice($article, 1), false];
        yield 'article without page permission' => ['article', 'tl_content', [$article[0], $article[2]], false];
        yield 'article outside of the page mounts' => ['article', 'tl_content', \array_slice($article, 0, 2), false];
        yield 'page settings need the page module' => ['article', 'tl_page', $article, false];
        yield 'page settings' => ['article', 'tl_page', ['contao_user.modules page', 'contao_user.can_edit_page 5', 'contao_user.pagemounts 5'], true];
        yield 'news' => ['news', 'tl_news', ['contao_user.modules news', 'contao_user.news 5'], true];
        yield 'another news archive' => ['news', 'tl_news', ['contao_user.modules news', 'contao_user.news 6'], false];
    }
}
