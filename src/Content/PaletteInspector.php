<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Content;

use Contao\Controller;
use Contao\CoreBundle\Framework\ContaoFramework;

/**
 * Tells which fields a content element or a form field really uses. If an editor changes
 * the type of a record, the values of the previous type remain in the database.
 */
class PaletteInspector
{
    /** @var array<string, array<string, string>> */
    private array $palettes = [];

    public function __construct(private readonly ContaoFramework $framework)
    {
    }

    public function hasField(string $type, string $field, string $table = 'tl_content'): bool
    {
        if (!isset($this->palettes[$table])) {
            $this->framework->initialize();
            $this->framework->getAdapter(Controller::class)->loadDataContainer($table);
            $this->palettes[$table] = array_filter($GLOBALS['TL_DCA'][$table]['palettes'] ?? [], is_string(...));
        }

        return (bool) preg_match('/(?:^|[,;])'.preg_quote($field, '/').'(?:[,;]|$)/', $this->palettes[$table][$type] ?? '');
    }
}
