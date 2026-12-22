<?php

namespace App\Exceptions;

use RuntimeException;

/** PayMongo refused, or could not be reached. The code is its HTTP status, or 0 when there was no answer. */
class PaymongoException extends RuntimeException
{
    /** It surely did nothing. With no answer or a server error, it may have. */
    public function isRefusal(): bool
    {
        return $this->getCode() >= 400 && $this->getCode() < 500;
    }
}
