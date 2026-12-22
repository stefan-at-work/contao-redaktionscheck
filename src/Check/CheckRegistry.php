<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

final class CheckRegistry
{
    /** @var array<string, CheckInterface> */
    private array $checks = [];

    /**
     * @param iterable<CheckInterface> $checks
     */
    public function __construct(iterable $checks)
    {
        foreach ($checks as $check) {
            $this->checks[$check->getId()] = $check;
        }

        // Errors first, then alphabetically to keep the order stable
        uasort($this->checks, static fn (CheckInterface $a, CheckInterface $b): int => [Severity::Error !== $a->getSeverity(), $a->getId()] <=> [Severity::Error !== $b->getSeverity(), $b->getId()]);
    }

    /**
     * @return array<string, CheckInterface>
     */
    public function all(): array
    {
        return $this->checks;
    }

    public function get(string $id): CheckInterface|null
    {
        return $this->checks[$id] ?? null;
    }
}
