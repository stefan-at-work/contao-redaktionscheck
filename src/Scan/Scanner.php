<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Scan;

use Doctrine\DBAL\Exception as DatabaseException;
use Psr\Log\LoggerInterface;
use StefanAtWork\RedaktionscheckBundle\Check\CheckInterface;
use StefanAtWork\RedaktionscheckBundle\Check\CheckRegistry;
use StefanAtWork\RedaktionscheckBundle\Check\Violation;
use StefanAtWork\RedaktionscheckBundle\Content\Subject;
use StefanAtWork\RedaktionscheckBundle\Content\SubjectCollector;
use StefanAtWork\RedaktionscheckBundle\Content\Text;
use StefanAtWork\RedaktionscheckBundle\ImageText\ImageTextCollector;

class Scanner
{
    private const MAX_RELATED_PAGES = 50;

    /** The next findings of the same record appear after the first ones have been solved */
    private const MAX_FINDINGS_PER_ITEM = 100;

    public function __construct(
        private readonly SubjectCollector $collector,
        private readonly CheckRegistry $checks,
        private readonly FindingRepository $repository,
        private readonly ImageTextCollector $imageTexts,
        private readonly string $secret,
        private readonly LoggerInterface|null $logger = null,
    ) {
    }

    public function scan(): ScanResult
    {
        $rows = [];
        $subjects = 0;
        $items = 0;
        $skipped = 0;
        $renamed = [];

        foreach ($this->collector->collect() as $subject) {
            ++$subjects;
            $items += \count($subject->items);
            $skipped += $subject->skipped;
            $this->imageTexts->addTexts($subject);

            foreach ($this->checks->all() as $check) {
                try {
                    $rows += $this->run($check, $subject, $renamed);
                } catch (DatabaseException $exception) {
                    throw $exception;
                } catch (\Throwable $exception) {
                    // A single check must not stop the scan
                    ++$skipped;
                    $this->logger?->error(\sprintf('Redaktionscheck: The check "%s" failed for %s ID %d: %s', $check->getId(), $subject->area->value, $subject->id, Text::excerpt($exception->getMessage(), 200)), ['exception' => $exception]);
                }
            }
        }

        $this->imageTexts->finish();

        $result = new ScanResult($subjects, $items, \count($rows), $skipped);
        $this->repository->replaceAll(array_values($rows), $result, $renamed);

        return $result;
    }

    /**
     * @param array<string, string> $renamed
     *
     * @return array<string, array<string, int|string>> The findings by fingerprint
     */
    private function run(CheckInterface $check, Subject $subject, array &$renamed): array
    {
        $rows = [];
        $counts = [];

        foreach ($check->check($subject) as $violation) {
            $fingerprint = $this->fingerprint($check, $violation);

            if ($violation->relatedPages) {
                // Everybody who can guess the titles could check them against a plain hash
                $secret = hash_hmac('sha1', $fingerprint, $this->secret);
                $renamed[$fingerprint] = $secret;
                $fingerprint = $secret;
            }

            if (isset($rows[$fingerprint])) {
                continue;
            }

            $item = $violation->item->table.'.'.$violation->item->id;
            $counts[$item] = ($counts[$item] ?? 0) + 1;

            if ($counts[$item] > self::MAX_FINDINGS_PER_ITEM) {
                continue;
            }

            $rows[$fingerprint] = $this->createRow($subject, $check, $violation, $fingerprint);
        }

        return $rows;
    }

    private function fingerprint(CheckInterface $check, Violation $violation): string
    {
        return sha1(implode('|', [$check->getId(), $violation->item->table, $violation->item->id, $violation->excerpt]));
    }

    /**
     * @return array<string, int|string>
     */
    private function createRow(Subject $subject, CheckInterface $check, Violation $violation, string $fingerprint): array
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
            'fingerprint' => $fingerprint,
        ];
    }
}
