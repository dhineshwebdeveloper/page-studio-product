<?php

namespace App\Livewire\Billing;

use App\Billing\Billing;
use App\Billing\BillingException;
use App\Billing\Gateway;
use App\Billing\Stripe;
use App\Models\ActivityLog;
use App\Models\Site;
use App\Support\CurrentWorkspace;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Plan, trial and use of this month. The card itself is only ever typed at Stripe or Razorpay. */
#[Title('Billing')]
class Index extends Component
{
    public string $gateway = '';

    public function mount(): void
    {
        $this->authorize('workspace.view');
        $this->gateway = (string) array_key_first(Gateway::ready());

        // Back from Stripe: do not wait for the webhook.
        $session = request()->query('paid');
        if (is_string($session) && auth()->user()->can('billing.manage') && ($stripe = Gateway::ready()['stripe'] ?? null) instanceof Stripe) {
            try {
                if ($id = $stripe->fromCheckout($session, app(CurrentWorkspace::class)->require())) {
                    Billing::sync($stripe, $id);
                }
            } catch (BillingException) {
                // The webhook will bring it.
            }
        }
    }

    public function choose(string $plan)
    {
        $this->authorize('billing.manage');
        $this->resetErrorBag();
        $gateway = Gateway::ready()[$this->gateway] ?? null;
        abort_unless($gateway && config("billing.plans.$plan"), 404);
        $old = Billing::subscription();
        if ($old?->is_good) {
            $this->addError('plan', 'There is already a plan. Cancel or change it first.');

            return null;
        }
        if (! config("billing.plans.$plan.{$this->gateway}")) {
            $this->addError('plan', 'This plan cannot be bought this way yet.');

            return null;
        }
        $workspace = app(CurrentWorkspace::class)->require();
        try {
            $url = $gateway->start($workspace, auth()->user(), $plan, Billing::trialEnd($workspace), $old);
        } catch (BillingException $e) {
            $this->addError('plan', $e->getMessage());

            return null;
        }
        ActivityLog::record('billing.started', 'Went to payment for '.config("billing.plans.$plan.name"));

        return $this->redirect($url);
    }

    /** Ask the payment service what the state is. */
    public function refreshState(): void
    {
        $this->authorize('billing.manage');
        if (! $sub = Billing::subscription()) {
            return;
        }
        try {
            $sub = Billing::sync($sub->gatewayClient(), $sub->gateway_id) ?? $sub;
            $this->dispatch('notify', message: $sub->is_good ? 'Your plan is active.' : 'No payment was approved yet.');
        } catch (BillingException $e) {
            $this->addError('plan', $e->getMessage());
        }
    }

    public function manage()
    {
        $this->authorize('billing.manage');
        try {
            $url = ($sub = Billing::subscription())?->customer_id ? $sub->gatewayClient()->manageUrl($sub) : null;
        } catch (BillingException $e) {
            $this->addError('plan', $e->getMessage());

            return null;
        }

        return $url ? $this->redirect($url) : null;
    }

    public function cancel(): void
    {
        $this->authorize('billing.manage');
        $sub = Billing::subscription();
        if (! $sub?->is_good) {
            return;
        }
        try {
            $sub->gatewayClient()->cancel($sub, false);
            Billing::sync($sub->gatewayClient(), $sub->gateway_id);
            // Razorpay does not report a cancellation at the end of the month clearly, so note it here.
            $sub->refresh();
            if ($sub->is_good) {
                $sub->update(['ends_after_period' => true]);
            }
        } catch (BillingException $e) {
            $this->addError('plan', $e->getMessage());

            return;
        }
        ActivityLog::record('billing.cancelled', 'Cancelled the plan');
        $this->dispatch('notify', message: 'The plan is cancelled. Nothing more will be charged.');
    }

    public function render()
    {
        $workspace = app(CurrentWorkspace::class)->require();

        return view('livewire.billing.index', [
            'isOn' => Billing::isOn(),
            'sub' => Billing::subscription(),
            'plan' => Billing::plan(),
            'plans' => config('billing.plans'),
            'gateways' => Gateway::ready(),
            'trialEnd' => Billing::trialEnd($workspace),
            'used' => ['pages' => Billing::pagesUsed(), 'members' => $workspace->members()->count() + $workspace->invitations()->count(), 'sites' => Site::count()],
            'canPay' => auth()->user()->can('billing.manage'),
            'tz' => $workspace->timezone,
        ]);
    }
}
