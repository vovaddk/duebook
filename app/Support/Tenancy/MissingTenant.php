<?php

namespace App\Support\Tenancy;

use LogicException;

final class MissingTenant extends LogicException
{
    public function __construct()
    {
        parent::__construct('A company-owned model was used without a current company.');
    }
}
