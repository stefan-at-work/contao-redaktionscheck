<?php

declare(strict_types=1);

use Contao\DC_Table;

$GLOBALS['TL_DCA']['tl_redaktionscheck_finding'] = [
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
        'checkId' => ['sql' => ['type' => 'string', 'length' => 64, 'default' => '']],
        'severity' => ['sql' => ['type' => 'string', 'length' => 16, 'default' => '']],
        'area' => ['sql' => ['type' => 'string', 'length' => 16, 'default' => '']],
        'subjectId' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'parentId' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'subjectTitle' => ['sql' => ['type' => 'string', 'length' => 255, 'default' => '']],
        'context' => ['sql' => ['type' => 'string', 'length' => 255, 'default' => '']],
        'itemTable' => ['sql' => ['type' => 'string', 'length' => 64, 'default' => '']],
        'itemId' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'itemType' => ['sql' => ['type' => 'string', 'length' => 64, 'default' => '']],
        'itemLabel' => ['sql' => ['type' => 'string', 'length' => 255, 'default' => '']],
        'excerpt' => ['sql' => ['type' => 'text', 'notnull' => false]],
        'file' => ['sql' => ['type' => 'text', 'notnull' => false]],
        // JSON, used to check the permissions
        'sourceFiles' => ['sql' => ['type' => 'text', 'notnull' => false]],
        'relatedPages' => ['sql' => ['type' => 'text', 'notnull' => false]],
        'published' => ['sql' => ['type' => 'boolean', 'default' => false]],
        'fingerprint' => ['sql' => ['type' => 'string', 'length' => 40, 'fixed' => true, 'default' => '', 'platformOptions' => ['collation' => 'ascii_bin']]],
    ],
];
