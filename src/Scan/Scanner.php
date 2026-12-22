<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Scan;

use StefanAtWork\RedaktionscheckBundle\Check\CheckInterface;
use StefanAtWork\RedaktionscheckBundle\Check\CheckRegistry;
use StefanAtWork\RedaktionscheckBundle\Check\Violation;
use StefanAtWork\RedaktionscheckBundle\Content\Subject;
use StefanAtWork\RedaktionscheckBundle\Content\SubjectCollector;
use StefanAtWork\RedaktionscheckBundle\ImageText\ImageTextCollector;

class Scanner
{
    private const MAX_RELATED_PAGES = 50;

    public function __construct(
        private readonly SubjectCollector $collector,
        private readonly CheckRegistry $checks,
        private readonly FindingRepository $repository,
        private readonly ImageTextCollector $imageTexts,
    ) {
    }

    public function scan(): ScanResult
    {
        $rows = [];
        $subjects = 0;
        $items = 0;

        foreach ($this->collector->collect() as $subject) {
            ++$subjects;
            $items += \count($subject->items);
            $this->imageTexts->addTexts($subject);

            foreach ($this->checks->all() as $check) {
                foreach ($check->check($subject) as $violation) {
                    $row = $this->createRow($subject, $check, $violation);
                    $rows[$row['fingerprint']] ??= $row;
                }
            }
        }

        $this->imageTexts->finish();

        $result = new ScanResult($subjects, $items, \count($rows));
        $this->repository->replaceAll(array_values($rows), $result);

        return $result;
    }

    /**
     * @return array<string, int|string>
     */
    private function createRow(Subject $subject, CheckInterface $check, Violation $violation): array
    {
        $item = $violation->item;

        return [
            'tstamp' => time(),
            'checkId' => $check->getId(),
            'severity' => $check->getSeverity()->value,
            'area' => $subject->area->value,
            'subjectId' => $subject->id,
            'parentId' => $subject->parentId,
            'subjectTitle' => mb_substr($subject->title, 0, 255),
            'context' => mb_substr($subject->context, 0, 255),
            'itemTable' => $item->table,
            'itemId' => $item->id,
            'itemType' => $item->type,
            'itemLabel' => mb_substr($item->label, 0, 255),
            // The titles of other pages are only shown after checking the permissions, see FindingAccess
            'excerpt' => $violation->relatedPages ? '' : mb_substr($violation->excerpt, 0, 1000),
            'file' => $violation->file,
            'sourceFiles' => json_encode(array_values(array_unique(array_filter([$item->contentFile, ...$violation->sourceFiles]))), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            'relatedPages' => json_encode(\array_slice($violation->relatedPages, 0, self::MAX_RELATED_PAGES, true), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            'published' => (int) $item->published,
            'fingerprint' => sha1(implode('|', [$check->getId(), $item->table, $item->id, $violation->excerpt])),
        ];
    }
}
