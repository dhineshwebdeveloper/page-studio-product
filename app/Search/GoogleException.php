<?php

namespace App\Search;

/** Google said no, worded for people. $retryable: trying again later may help. */
class GoogleException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable = false)
    {
        parent::__construct($message);
    }
}
