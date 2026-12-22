<?php

declare(strict_types=1);

use Contao\DC_Table;

$GLOBALS['TL_DCA']['tl_redaktionscheck_confirmation'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'closed' => true,
        'notEditable' => true,
        'notDeletable' => true,
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'fingerprint' => 'unique',
            ],
        ],
    ],
    'fields' => [
        'id' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'autoincrement' => true]],
        'tstamp' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'fingerprint' => ['sql' => ['type' => 'string', 'length' => 40, 'fixed' => true, 'default' => '', 'platformOptions' => ['collation' => 'ascii_bin']]],
        'username' => ['sql' => ['type' => 'string', 'length' => 255, 'default' => '']],
    ],
];
