<?php

namespace App\Enums;

/** Where a page is on its way from data row to live page. */
enum PageStatus: string
{
    case Waiting = 'waiting';
    case Queued = 'queued';
    case Writing = 'writing';
    case Failed = 'failed';
    case ToCheck = 'to_check';
    case Approved = 'approved';
    case Publishing = 'publishing';
    case Rejected = 'rejected';
    case Live = 'live';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Waiting',
            self::Queued => 'In the queue',
            self::Writing => 'Writing',
            self::Failed => 'Failed',
            self::ToCheck => 'To check',
            self::Approved => 'Approved',
            self::Publishing => 'Publishing',
            self::Rejected => 'Rejected',
            self::Live => 'Live',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Approved, self::Live => 'pos',
            self::Failed, self::Rejected => 'neg',
            self::ToCheck => 'warn',
            self::Queued, self::Writing, self::Publishing => 'busy',
            default => '',
        };
    }

    /** The AI or the publisher has it, or is about to: nobody may change the page now. */
    public function isBusy(): bool
    {
        return in_array($this, [self::Queued, self::Writing, self::Publishing], true);
    }

    /**
     * The stages people see, each made of one or more statuses.
     *
     * @return array<string, array{label: string, what: string, statuses: list<self>}>
     */
    public static function stages(): array
    {
        return [
            'waiting' => ['label' => 'Waiting', 'what' => 'Data rows not written yet', 'statuses' => [self::Waiting, self::Failed]],
            'writing' => ['label' => 'Writing', 'what' => 'With the AI now', 'statuses' => [self::Queued, self::Writing]],
            'to_check' => ['label' => 'To check', 'what' => 'Waiting for a person to review', 'statuses' => [self::ToCheck]],
            'approved' => ['label' => 'Approved', 'what' => 'Ready to publish', 'statuses' => [self::Approved, self::Publishing]],
            'live' => ['label' => 'Live', 'what' => 'Published on your website', 'statuses' => [self::Live]],
            'rejected' => ['label' => 'Rejected', 'what' => 'Turned down in review', 'statuses' => [self::Rejected]],
        ];
    }
}
