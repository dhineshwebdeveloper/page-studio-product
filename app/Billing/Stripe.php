<?php

namespace App\Billing;

use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class Stripe extends Gateway
{
    private const VERSION = '2026-12-16.endive';

    public function key(): string
    {
        return 'stripe';
    }

    public function label(): string
    {
        return 'Card, worldwide (Stripe)';
    }

    public function isReady(): bool
    {
        return (bool) config('billing.stripe.secret');
    }

    public function start(Workspace $workspace, User $owner, string $plan, ?CarbonInterface $trialEnd, ?Subscription $old): string
    {
        $sub = ['metadata' => ['workspace' => $workspace->public_id]];
        if ($trialEnd) {
            $sub['trial_end'] = $trialEnd->getTimestamp();
        }
        $customer = $old?->gateway === 'stripe' ? $old->customer_id : null;
        $r = $this->send(fn () => $this->http()->post($this->url('/checkout/sessions'), [
            'mode' => 'subscription',
            'line_items' => [['price' => config("billing.plans.$plan.stripe"), 'quantity' => 1]],
            'subscription_data' => $sub,
            'payment_method_collection' => 'always',
            'client_reference_id' => $workspace->public_id,
            'success_url' => route('billing').'?paid={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('billing'),
        ] + ($customer ? ['customer' => $customer] : ['customer_email' => $owner->email])));

        return (string) $r->json('url');
    }

    /** The subscription a finished checkout made, only for the workspace that started it. */
    public function fromCheckout(string $session, Workspace $workspace): ?string
    {
        if (! preg_match('/^cs_[A-Za-z0-9_]{5,200}$/', $session)) {
            return null;
        }
        $r = $this->send(fn () => $this->http()->get($this->url("/checkout/sessions/$session")));

        return $r->json('client_reference_id') === $workspace->public_id ? $r->json('subscription') : null;
    }

    public function read(string $id): SubscriptionState
    {
        $s = $this->send(fn () => $this->http()->get($this->url('/subscriptions/'.rawurlencode($id))))->json();
        $item = $s['items']['data'][0] ?? [];

        return new SubscriptionState(
            id: $s['id'], workspace: $s['metadata']['workspace'] ?? null, status: $s['status'],
            // Past due: Stripe is still trying the card, so the company goes on for now.
            isGood: in_array($s['status'], ['trialing', 'active', 'past_due'], true),
            plan: $this->planOf($item['price']['id'] ?? null), customer: $s['customer'] ?? null,
            trialEnd: $s['trial_end'] ?? null, periodEnd: $item['current_period_end'] ?? null,
            endsAfterPeriod: (bool) ($s['cancel_at_period_end'] ?? false),
        );
    }

    public function cancel(Subscription $subscription, bool $now): void
    {
        $url = $this->url('/subscriptions/'.rawurlencode($subscription->gateway_id));
        $this->send(fn () => $now ? $this->http()->delete($url) : $this->http()->post($url, ['cancel_at_period_end' => 'true']));
    }

    public function manageUrl(Subscription $subscription): ?string
    {
        return $this->send(fn () => $this->http()->post($this->url('/billing_portal/sessions'), ['customer' => $subscription->customer_id, 'return_url' => route('billing')]))->json('url');
    }

    public function webhook(Request $request): ?string
    {
        $secret = (string) config('billing.stripe.webhook_secret');
        $time = null;
        $signatures = [];
        foreach (explode(',', (string) $request->header('Stripe-Signature')) as $part) {
            [$k, $v] = explode('=', trim($part), 2) + [1 => ''];
            if ($k === 't') {
                $time = $v;
            } elseif ($k === 'v1') {
                $signatures[] = $v;
            }
        }
        $expected = hash_hmac('sha256', "$time.".$request->getContent(), $secret);
        $genuine = $secret !== '' && ctype_digit((string) $time) && abs(now()->getTimestamp() - (int) $time) <= 300
            && array_filter($signatures, fn ($s) => hash_equals($expected, $s));
        if (! $genuine) {
            throw new BillingException('Bad signature.');
        }
        $object = $request->json('data.object');

        return match ($object['object'] ?? null) {
            'subscription' => $object['id'],
            'checkout.session' => $object['subscription'] ?? null,
            default => null,
        };
    }

    private function url(string $path): string
    {
        return config('billing.stripe.base').$path;
    }

    private function http(): PendingRequest
    {
        return Http::asForm()->timeout(30)->withToken(config('billing.stripe.secret'))->withHeaders(['Stripe-Version' => self::VERSION]);
    }
}
