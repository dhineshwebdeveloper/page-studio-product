<?php

namespace App\Ai;

/** What an AI provider returned, with the tokens the company pays for. */
class AiText
{
    public function __construct(public readonly string $text, public readonly int $tokensIn = 0, public readonly int $tokensOut = 0) {}
}
