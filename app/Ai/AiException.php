<?php

namespace App\Ai;

/** An AI call that did not work, worded for people. $retryable: trying again later may help. */
class AiException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable = false)
    {
        parent::__construct($message);
    }
}
