<?php

namespace App\Ai;

use App\Support\OutsideHttp;
use Illuminate\Http\Client\PendingRequest;

/** A company's own or any other AI service in OpenAI's format, at an address the company typed. */
class CustomAi extends CompatibleAi
{
    public function __construct(string $name, string $base)
    {
        parent::__construct($name, $base);
    }

    /** People run small services with odd model lists: show everything it offers. */
    protected function writes(array $model): bool
    {
        return true;
    }

    protected function client(string $key, int $timeout = 150): PendingRequest
    {
        return OutsideHttp::to($this->base)->acceptJson()->timeout($timeout)->when($key !== '', fn ($h) => $h->withToken($key));
    }
}
