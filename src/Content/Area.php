<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Content;

enum Area: string
{
    case Article = 'article';
    case News = 'news';
    case Event = 'calendar';
    case Faq = 'faq';
    case Form = 'form';
}
