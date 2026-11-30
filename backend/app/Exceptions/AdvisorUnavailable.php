<?php

namespace App\Exceptions;

use RuntimeException;

/** The advisor cannot answer right now: no Gemini key (NOT_CONFIGURED) or Gemini failed (BUSY). */
class AdvisorUnavailable extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
