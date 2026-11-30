<?php

declare(strict_types=1);

namespace App\Enum;

enum ContributorRole: string
{
    case Author = 'author';
    case Translator = 'translator';
    case Illustrator = 'illustrator';
    case Director = 'director';
    case Actor = 'actor';
}