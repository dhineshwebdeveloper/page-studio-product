<?php

namespace App\Billing;

use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class Razorpay extends Gateway
{
    private const MONTHS = 120; // Razorpay wants an end: ten years

    public function key(): string
    {
        return 'razorpay';
    }

    public function label(): string
    {
        return 'India: UPI, card or bank (Razorpay)';
    }

    public function isReady(): bool
    {
        return config('billing.razorpay.key') && config('billing.razorpay.secret');
    }

    public function start(Workspace $workspace, User $owner, string $plan, ?CarbonInterface $trialEnd, ?Subscription $old): string
    {
        $r = $this->send(fn () => $this->http()->post($this->url('/subscriptions'), [
            'plan_id' => config("billing.plans.$plan.razorpay"),
            'total_count' => self::MONTHS,
            'customer_notify' => true,
            'notes' => ['workspace' => $workspace->public_id],
        ] + ($trialEnd ? ['start_at' => $trialEnd->getTimestamp()] : [])));
        $url = (string) $r->json('short_url');
        // Razorpay does not send people back to us, so remember it and look again.
        Billing::store($workspace, 'razorpay', $this->state($r->json()), $url);

        return $url;
    }

    public function read(string $id): SubscriptionState
    {
        return $this->state($this->send(fn () => $this->http()->get($this->url('/subscriptions/'.rawurlencode($id))))->json());
    }

    private function state(array $s): SubscriptionState
    {
        return new SubscriptionState(
            id: $s['id'], workspace: $s['notes']['workspace'] ?? null, status: $s['status'],
            isGood: in_array($s['status'], ['authenticated', 'active', 'pending'], true), // pending: they retry the payment
            plan: $this->planOf($s['plan_id'] ?? null), customer: $s['customer_id'] ?? null,
            trialEnd: $s['status'] === 'authenticated' || $s['status'] === 'created' ? ($s['start_at'] ?? null) : null,
            periodEnd: $s['current_end'] ?? $s['charge_at'] ?? null,
            endsAfterPeriod: (bool) ($s['has_scheduled_changes'] ?? false) && ($s['schedule_change_at'] ?? '') === 'cycle_end' && ($s['remaining_count'] ?? 1) == 0,
        );
    }

    public function cancel(Subscription $subscription, bool $now): void
    {
        // Before the first charge there is no paid month to finish.
        $now = $now || $subscription->status !== 'active';
        $this->send(fn () => $this->http()->post($this->url('/subscriptions/'.rawurlencode($subscription->gateway_id).'/cancel'), ['cancel_at_cycle_end' => ! $now]));
    }

    public function webhook(Request $request): ?string
    {
        $secret = (string) config('billing.razorpay.webhook_secret');
        if ($secret === '' || ! hash_equals(hash_hmac('sha256', $request->getContent(), $secret), (string) $request->header('X-Razorpay-Signature'))) {
            throw new BillingException('Bad signature.');
        }

        return $request->json('payload.subscription.entity.id');
    }

    private function url(string $path): string
    {
        return config('billing.razorpay.base').$path;
    }

    private function http(): PendingRequest
    {
        return Http::asJson()->timeout(30)->withBasicAuth(config('billing.razorpay.key'), config('billing.razorpay.secret'));
    }
}
