<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Scan;

use StefanAtWork\RedaktionscheckBundle\Check\Severity;
use StefanAtWork\RedaktionscheckBundle\Content\Area;
use Symfony\Component\HttpFoundation\Request;

final readonly class Filter
{
    public const STATUS_OPEN = 'open';
    public const STATUS_CONFIRMED = 'confirmed';

    public function __construct(
        public string $status = self::STATUS_OPEN,
        public string $severity = '',
        public string $area = '',
        public string $check = '',
        public bool $publishedOnly = false,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $query = array_filter($request->query->all(), is_string(...));

        return new self(
            self::STATUS_CONFIRMED === ($query['status'] ?? '') ? self::STATUS_CONFIRMED : self::STATUS_OPEN,
            Severity::tryFrom($query['severity'] ?? '')?->value ?? '',
            Area::tryFrom($query['area'] ?? '')?->value ?? '',
            $query['check'] ?? '',
            '1' === ($query['published'] ?? ''),
        );
    }

    public function matches(array $finding): bool
    {
        return (null !== $finding['confirmedAt']) === (self::STATUS_CONFIRMED === $this->status)
            && ('' === $this->severity || $this->severity === $finding['severity'])
            && ('' === $this->area || $this->area === $finding['area'])
            && ('' === $this->check || $this->check === $finding['checkId'])
            && (!$this->publishedOnly || $finding['published']);
    }

    /**
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return array_filter([
            'status' => self::STATUS_OPEN === $this->status ? '' : $this->status,
            'severity' => $this->severity,
            'area' => $this->area,
            'check' => $this->check,
            'published' => $this->publishedOnly ? '1' : '',
        ]);
    }
}
