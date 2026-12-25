<?php

namespace App\Billing;

use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** One payment service. We never see a card: the owner pays on the service's own page. */
abstract class Gateway
{
    /** @var array<string, class-string<self>> */
    public const ALL = ['stripe' => Stripe::class, 'razorpay' => Razorpay::class];

    public static function for(string $gateway): self
    {
        $class = self::ALL[$gateway] ?? throw new \InvalidArgumentException("Unknown gateway $gateway.");

        return new $class;
    }

    /** @return array<string, self> the services whose keys are set */
    public static function ready(): array
    {
        return array_filter(array_map(fn ($class) => new $class, self::ALL), fn (self $g) => $g->isReady());
    }

    abstract public function key(): string;

    /** How the choice reads on screen. */
    abstract public function label(): string;

    abstract public function isReady(): bool;

    /** Start a subscription. @return string the page where the owner pays */
    abstract public function start(Workspace $workspace, User $owner, string $plan, ?CarbonInterface $trialEnd, ?Subscription $old): string;

    /** The subscription as it is now. */
    abstract public function read(string $id): SubscriptionState;

    abstract public function cancel(Subscription $subscription, bool $now): void;

    /** A page of the service to change the card or plan and see invoices, if it has one. */
    public function manageUrl(Subscription $subscription): ?string
    {
        return null;
    }

    /** Check a webhook's signature. @return ?string the subscription it is about; throws when it is not genuine */
    abstract public function webhook(Request $request): ?string;

    protected function planOf(?string $price): ?string
    {
        foreach (config('billing.plans') as $key => $plan) {
            if ($price && ($plan[$this->key()] ?? null) === $price) {
                return $key;
            }
        }

        return null;
    }

    /** @param  callable(): Response  $call */
    protected function send(callable $call): Response
    {
        try {
            $r = $call();
        } catch (ConnectionException) {
            throw new BillingException('The payment service could not be reached. Try again in a minute.');
        }
        if (! $r->successful()) {
            $detail = $r->json('error.message') ?? $r->json('error.description') ?? '';
            Log::warning("Payment service {$this->key()} answered {$r->status()}: ".mb_substr((string) $detail, 0, 300));
            throw new BillingException('The payment service did not accept this. Try again, or write to us if it stays.');
        }

        return $r;
    }
}
