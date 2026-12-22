<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

/**
 * Implement this interface to add your own checks. Services are registered
 * automatically. The texts are read from the translation domain "redaktionscheck":
 * "check.<id>.title" and "check.<id>.help".
 */
interface CheckInterface
{
    public function getId(): string;

    public function getSeverity(): Severity;

    /**
     * @return list<string> The WCAG 2.2 success criteria, e.g. "1.1.1"
     */
    public function getCriteria(): array;

    /**
     * Whether an editor can confirm that the finding is not a problem.
     */
    public function isConfirmable(): bool;

    /**
     * @return iterable<Violation>
     */
    public function check(Subject $subject): iterable;
}
