<?php

declare(strict_types=1);

use Contao\DC_Table;

$GLOBALS['TL_DCA']['tl_redaktionscheck_image'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'closed' => true,
        'notEditable' => true,
        'notDeletable' => true,
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'hash' => 'unique',
            ],
        ],
    ],
    'fields' => [
        'id' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'autoincrement' => true]],
        'tstamp' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        // Path and content of the file
        'hash' => ['sql' => ['type' => 'string', 'length' => 40, 'fixed' => true, 'default' => '', 'platformOptions' => ['collation' => 'ascii_bin']]],
        'path' => ['sql' => ['type' => 'text', 'notnull' => false]],
        // Null until the image has been searched for text
        'text' => ['sql' => ['type' => 'text', 'notnull' => false]],
    ],
];
