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

        $findings = [['area' => $area, 'itemTable' => $table, 'parentId' => 5]];

        $this->assertSame($expected ? $findings : [], (new FindingAccess($checker))->filter($findings));
    }

    #[DataProvider('duplicateTitles')]
    public function testHidesOtherPagesOutsideOfThePageMounts(string $excerpt, string $expected, int $hidden): void
    {
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static fn (string $attribute, mixed $subject): bool => 'contao_user.pagemounts' !== $attribute || \in_array($subject, [5, 6], true));

        $finding = (new FindingAccess($checker))->filter([['checkId' => 'duplicate_page_title', 'area' => 'article', 'itemTable' => 'tl_page', 'parentId' => 5, 'excerpt' => $excerpt]])[0];

        $this->assertSame([$expected, $hidden], [$finding['excerpt'], $finding['hiddenPages']]);
    }

    public static function duplicateTitles(): iterable
    {
        yield 'visible' => ['Kontakt (ID 6)', 'Kontakt (ID 6)', 0];
        yield 'hidden' => ['Kontakt (ID 7)', '', 1];
        yield 'both' => ['A, B (ID 7), Kontakt (ID 6), C (ID 8)', 'Kontakt (ID 6)', 2];
        yield 'cut off' => ['Kontakt (ID 6), Geheim (I', 'Kontakt (ID 6)', 0];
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
