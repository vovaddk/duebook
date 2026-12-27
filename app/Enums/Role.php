<?php

namespace App\Enums;

enum Role: string
{
    case Owner = 'owner';
    case Accountant = 'accountant';
    case Viewer = 'viewer';

    /** Owners and accountants work with documents and money; viewers only read. */
    public function canManageBooks(): bool
    {
        return $this !== self::Viewer;
    }
}
