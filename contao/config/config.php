<?php

declare(strict_types=1);

use StefanAtWork\RedaktionscheckBundle\RedaktionscheckBundle;

// Registering the module makes it available in the user and group permissions. The
// link in the navigation points to the controller, see MenuListener.
$GLOBALS['BE_MOD']['content'][RedaktionscheckBundle::MODULE] = [];
