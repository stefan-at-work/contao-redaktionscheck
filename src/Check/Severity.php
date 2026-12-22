<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Check;

enum Severity: string
{
    /** The data proves the problem. */
    case Error = 'error';

    /** A suspicion that a person has to assess. */
    case Review = 'review';
}
