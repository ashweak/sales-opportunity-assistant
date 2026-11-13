<?php

namespace App\Support;

/** A business-rule refusal with a user-safe message (one recovery action). */
class RuleViolation extends \RuntimeException
{
    public function __construct(string $message, public array $problems = [])
    {
        parent::__construct($message);
    }
}
