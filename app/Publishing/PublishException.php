<?php

namespace App\Publishing;

/** A page that could not be put online, worded for people. $retryable: trying again later may help. */
class PublishException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable = false)
    {
        parent::__construct($message);
    }
}
