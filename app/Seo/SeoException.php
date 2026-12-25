<?php

namespace App\Seo;

/** Something in the SEO work failed, worded for people. */
class SeoException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable = false)
    {
        parent::__construct($message);
    }
}
