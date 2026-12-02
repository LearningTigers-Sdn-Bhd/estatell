<?php

namespace App\Services\OwnerStatements;

use App\Models\OwnerStatement;

class OwnerStatementPdf
{
    public function render(OwnerStatement $statement): string
    {
        return "\0";
    }
}
