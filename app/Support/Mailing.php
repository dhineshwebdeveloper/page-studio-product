<?php

namespace App\Support;

/** Can this server send email at all? Until the MAIL lines in .env are filled in, emails only land in the log. */
class Mailing
{
    public static function isOff(): bool
    {
        return in_array(config('mail.default'), ['log', 'array'], true) && ! app()->runningUnitTests();
    }
}
