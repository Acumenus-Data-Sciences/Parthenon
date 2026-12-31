<?php

declare(strict_types=1);

namespace App\Audit\Exceptions;

use RuntimeException;

final class AuditWriteException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The required audit entry could not be recorded.');
    }
}
