<?php

namespace App\Billing;

use App\Enums\PageStatus;
use App\Models\Page;
use App\Models\PageVersion;
use App\Models\Site;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

/** What the current company may do. With no payment service set up, everything. */
class Billing
{
    public static function isOn(): bool
    {
        return Gateway::ready() !== [];
    }

    public static function subscription(): ?Subscription
    {
        return Subscription::first();
    }

    /** Why this company cannot write or publish now, or null. Reading, correcting and downloading always work. */
    public static function blocked(): ?string
    {
        if (! self::isOn() || self::subscription()?->is_good) {
            return null;
        }
        $ask = auth()->user()?->can('billing.manage') ? 'Choose a plan' : 'Ask the owner to choose a plan';

        return self::trialEnd(self::workspace()) ? "$ask to start the free months." : "$ask to go on writing and publishing.";
    }

    /** @return ?array{name: string, pages: int, members: int, sites: int} null: no limits */
    public static function plan(): ?array
    {
        $sub = self::isOn() ? self::subscription() : null;

        return $sub?->is_good && $sub->plan ? config("billing.plans.{$sub->plan}") : null;
    }

    /** Texts the AI wrote or is about to write this month. */
    public static function pagesUsed(): int
    {
        return PageVersion::where('source', 'ai')->where('created_at', '>=', now()->startOfMonth())->count()
            + Page::whereIn('status', [PageStatus::Queued, PageStatus::Writing])->count();
    }

    /** How many more texts this month; null = no limit. */
    public static function pagesLeft(): ?int
    {
        $plan = self::plan();

        return $plan ? max(0, $plan['pages'] - self::pagesUsed()) : null;
    }

    public static function membersFull(Workspace $workspace): bool
    {
        $plan = self::plan();

        return $plan && $workspace->members()->count() + $workspace->invitations()->count() >= $plan['members'];
    }

    public static function sitesFull(): bool
    {
        $plan = self::plan();

        return $plan && Site::count() >= $plan['sites'];
    }

    /** Until when a new subscription is free, or null. One trial per owner, and a restart keeps the first end. */
    public static function trialEnd(Workspace $workspace): ?CarbonInterface
    {
        if ($workspace->trial_ends_at) {
            // Stripe wants at least 48 hours.
            return $workspace->trial_ends_at->gt(now()->addHours(49)) ? $workspace->trial_ends_at : null;
        }
        $had = Workspace::withTrashed()->where('owner_id', $workspace->owner_id)->whereNotNull('trial_ends_at')->exists();

        return $had ? null : now()->addMonths(config('billing.trial_months'));
    }

    /**
     * Copy a subscription from the payment service. Webhooks only say that something changed; the state is always
     * read again, so late, repeated or reordered messages do no harm.
     */
    public static function sync(Gateway $gateway, string $id): ?Subscription
    {
        $state = $gateway->read($id);
        $workspace = $state->workspace ? Workspace::withTrashed()->where('public_id', $state->workspace)->first() : null;
        if (! $workspace) {
            return null; // Someone else's subscription on the same account.
        }

        return self::store($workspace, $gateway->key(), $state);
    }

    public static function store(Workspace $workspace, string $gateway, SubscriptionState $state, ?string $payUrl = null): ?Subscription
    {
        return app(CurrentWorkspace::class)->run($workspace, function () use ($workspace, $gateway, $state, $payUrl) {
            $row = Subscription::first();
            if ($row && $row->gateway_id !== $state->id && $row->is_good) {
                if ($state->isGood) {
                    Log::error("Workspace {$workspace->public_id} pays twice: {$row->gateway_id} and {$state->id}.");
                }

                return $row; // News about an older subscription.
            }
            if ($row && $row->gateway_id !== $state->id && ! $state->isGood && $payUrl === null) {
                return $row;
            }
            $row ??= new Subscription;
            $isNew = $row->gateway_id !== $state->id;
            if ($state->isGood && ! $state->plan) {
                Log::warning("Workspace {$workspace->public_id}: the price of {$state->id} belongs to no plan in config/billing.php."); // An old price keeps its plan.
            }
            $row->fill([
                'gateway' => $gateway, 'gateway_id' => $state->id, 'customer_id' => $state->customer ?? ($isNew ? null : $row->customer_id),
                'plan' => $state->plan ?? ($isNew ? null : $row->plan), 'status' => $state->status, 'is_good' => $state->isGood,
                'pay_url' => $payUrl ?? ($isNew ? null : $row->pay_url),
                'trial_ends_at' => $state->trialEnd ? now()->setTimestamp($state->trialEnd) : null,
                'period_ends_at' => $state->periodEnd ? now()->setTimestamp($state->periodEnd) : null,
                // Razorpay does not report this clearly, so what we noted when cancelling stays.
                'ends_after_period' => $state->endsAfterPeriod || ($gateway === 'razorpay' && ! $isNew && $row->ends_after_period),
            ])->save();
            if ($state->isGood && ! $workspace->trial_ends_at) {
                $workspace->forceFill(['trial_ends_at' => $row->trial_ends_at ?? now()])->save();
            }

            return $row;
        });
    }

    private static function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->require();
    }
}
