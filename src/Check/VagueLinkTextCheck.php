<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

use StefanAtWork\RedaktionscheckBundle\Content\Subject;

final class VagueLinkTextCheck implements CheckInterface
{
    private const TEXTS = [
        // German
        'hier', 'hier klicken', 'klick hier', 'klicke hier', 'klicken sie hier', 'bitte hier klicken',
        'mehr', 'mehr dazu', 'mehr erfahren', 'mehr infos', 'mehr informationen', 'mehr lesen',
        'weiter', 'weiterlesen', 'weitere infos', 'weitere informationen', 'details', 'link', 'zum link',
        'download', 'herunterladen', 'öffnen', 'ansehen', 'anzeigen', 'jetzt lesen', 'infos', 'dieser link',
        // English
        'here', 'click here', 'more', 'read more', 'learn more', 'more info', 'more information',
        'continue', 'continue reading', 'this link', 'view', 'open',
    ];

    /** @var list<string> */
    private readonly array $texts;

    /**
     * @param list<string> $additionalTexts
     */
    public function __construct(array $additionalTexts = [])
    {
        $this->texts = [...self::TEXTS, ...array_map(self::normalize(...), $additionalTexts)];
    }

    public function getId(): string
    {
        return 'vague_link_text';
    }

    public function getSeverity(): Severity
    {
        return Severity::Review;
    }

    public function getCriteria(): array
    {
        return ['2.4.4'];
    }

    public function isConfirmable(): bool
    {
        return true;
    }

    public function check(Subject $subject): iterable
    {
        foreach ($subject->items as $item) {
            foreach ($item->links as $link) {
                if ($this->isVague($link->name)) {
                    yield new Violation($item, $link->name.' → '.$link->href);
                }
            }
        }
    }

    public function isVague(string $text): bool
    {
        return \in_array(self::normalize($text), $this->texts, true);
    }

    private static function normalize(string $text): string
    {
        // Ignore case, arrows and punctuation around the text
        return match (preg_match('/[\p{L}\p{N}](?:.*[\p{L}\p{N}])?/su', $text, $match)) {
            1 => mb_strtolower($match[0]),
            0 => '',
            default => mb_strtolower($text),
        };
    }
}
