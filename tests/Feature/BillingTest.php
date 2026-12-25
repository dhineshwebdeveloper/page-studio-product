<?php

use App\Billing\Billing;
use App\Enums\PageStatus;
use App\Enums\Role;
use App\Livewire\Billing\Index;
use App\Livewire\Pages\Index as PageIndex;
use App\Livewire\Sites\Index as Sites;
use App\Livewire\Team\Members;
use App\Livewire\Workspace\Settings;
use App\Models\Page;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Writing\WriteQueue;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function billingOn(): void
{
    config([
        'billing.stripe.secret' => 'sk_test_x', 'billing.stripe.webhook_secret' => 'whsec_x', 'billing.plans.starter.stripe' => 'price_s', 'billing.plans.growth.stripe' => 'price_g',
        'billing.razorpay.key' => 'rzp_x', 'billing.razorpay.secret' => 'y', 'billing.razorpay.webhook_secret' => 'rz_hook', 'billing.plans.starter.razorpay' => 'plan_s',
    ]);
}

function stripeSub(Workspace $ws, array $with = []): array
{
    return $with + ['id' => 'sub_1', 'object' => 'subscription', 'status' => 'trialing', 'customer' => 'cus_1', 'metadata' => ['workspace' => $ws->public_id], 'cancel_at_period_end' => false,
        'trial_end' => now()->addMonths(3)->getTimestamp(), 'items' => ['data' => [['price' => ['id' => 'price_s'], 'current_period_end' => now()->addMonths(3)->getTimestamp()]]]];
}

function stripeHook(array $object, ?string $secret = 'whsec_x', ?int $time = null)
{
    $body = json_encode(['type' => 'customer.subscription.updated', 'data' => ['object' => $object]]);
    $time ??= now()->getTimestamp();

    return test()->call('POST', '/webhooks/stripe', server: ['HTTP_STRIPE_SIGNATURE' => "t=$time,v1=".hash_hmac('sha256', "$time.$body", $secret), 'CONTENT_TYPE' => 'application/json'], content: $body);
}

function goodPlan(string $plan = 'starter', array $with = []): Subscription
{
    return Subscription::create($with + ['gateway' => 'stripe', 'gateway_id' => 'sub_1', 'customer_id' => 'cus_1', 'plan' => $plan, 'status' => 'active', 'is_good' => true]);
}

it('leaves everything free and open without payment keys', function () {
    actAs(owner());
    expect(Billing::blocked())->toBeNull()->and(Billing::pagesLeft())->toBeNull();
    $this->get('/billing')->assertOk()->assertSee('Everything is free to use');
    $this->post('/webhooks/stripe')->assertNotFound();
});

it('blocks writing and publishing until a plan is chosen, but not reading', function () {
    $owner = actAs(owner());
    billingOn();
    expect(Billing::blocked())->toBe('Choose a plan to start the free months.')->and(WriteQueue::fix()[0])->toBe('billing');
    $this->get('/pages')->assertOk();
    actAs(member($owner->currentWorkspace, Role::Editor));
    expect(Billing::blocked())->toStartWith('Ask the owner');
    Livewire::test(Index::class)->call('choose', 'starter')->assertForbidden();
});

it('starts a Stripe checkout with a card and three free months', function () {
    $owner = actAs(owner());
    billingOn();
    Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/1'])]);
    Livewire::test(Index::class)->call('choose', 'starter')->assertRedirect('https://checkout.stripe.com/c/1');
    Http::assertSent(fn ($r) => $r['line_items'][0]['price'] === 'price_s' && $r['payment_method_collection'] === 'always' && $r['customer_email'] === $owner->email
        && abs($r['subscription_data']['trial_end'] - now()->addMonths(3)->getTimestamp()) < 60);
    expect(Subscription::count())->toBe(0);
});

it('takes the plan over on the way back, only for the workspace that paid', function () {
    $owner = actAs(owner());
    billingOn();
    $ws = $owner->currentWorkspace;
    $for = $ws->public_id;
    Http::fake(['*/checkout/sessions/*' => function () use (&$for) {
        return Http::response(['client_reference_id' => $for, 'subscription' => 'sub_1']);
    }, '*/subscriptions/sub_1' => Http::response(stripeSub($ws))]);
    $for = 'someone-else';
    $this->get('/billing?paid=cs_test_12345')->assertOk();
    expect(Subscription::count())->toBe(0);
    $for = $ws->public_id;
    $this->get('/billing?paid=cs_test_12345')->assertOk()->assertSee('Free until')->assertSee('Starter');
    expect(Billing::blocked())->toBeNull()->and($ws->fresh()->trial_ends_at)->not->toBeNull();
});

it('accepts only signed, fresh Stripe messages and reads the state itself', function () {
    $owner = actAs(owner());
    billingOn();
    $ws = $owner->currentWorkspace;
    $live = stripeSub($ws);
    Http::fake(['*' => function () use (&$live) {
        return Http::response($live);
    }]);
    stripeHook(stripeSub($ws), 'wrong')->assertBadRequest();
    stripeHook(stripeSub($ws), 'whsec_x', now()->subHour()->getTimestamp())->assertBadRequest();
    Http::assertNothingSent();

    // The message is old and says "canceled"; Stripe itself says it runs.
    stripeHook(stripeSub($ws, ['status' => 'canceled']))->assertNoContent();
    expect(Subscription::first())->is_good->toBeTrue()->plan->toBe('starter');

    $live = stripeSub($ws, ['status' => 'canceled']);
    stripeHook(stripeSub($ws))->assertNoContent();
    expect(Billing::blocked())->not->toBeNull();

    // A subscription of something else on the same Stripe account.
    $live = stripeSub($ws, ['id' => 'sub_9', 'metadata' => []]);
    stripeHook($live)->assertNoContent();
    expect(Subscription::withoutGlobalScopes()->count())->toBe(1);
});

it('does not let an old subscription replace the good one', function () {
    $owner = actAs(owner());
    billingOn();
    goodPlan('growth', ['gateway_id' => 'sub_new']);
    Http::fake(['*' => Http::response(stripeSub($owner->currentWorkspace, ['id' => 'sub_old', 'status' => 'canceled']))]);
    stripeHook(['id' => 'sub_old', 'object' => 'subscription'])->assertNoContent();
    expect(Subscription::first())->gateway_id->toBe('sub_new')->is_good->toBeTrue();
});

it('gives one trial per owner', function () {
    $owner = actAs(owner());
    $ws = $owner->currentWorkspace;
    expect(Billing::trialEnd($ws))->not->toBeNull();
    $ws->forceFill(['trial_ends_at' => now()->addDays(20)])->save();
    expect(Billing::trialEnd($ws)->isSameDay(now()->addDays(20)))->toBeTrue();
    $second = Workspace::createFor($owner, 'Second');
    expect(Billing::trialEnd($second))->toBeNull();
    $ws->forceFill(['trial_ends_at' => now()->subDay()])->save();
    expect(Billing::trialEnd($ws))->toBeNull();
});

it('runs a Razorpay plan from approval to cancellation', function () {
    $owner = actAs(owner());
    billingOn();
    $sub = ['id' => 'sub_r', 'status' => 'created', 'plan_id' => 'plan_s', 'short_url' => 'https://rzp.io/i/x', 'start_at' => now()->addMonths(3)->getTimestamp(), 'notes' => ['workspace' => $owner->currentWorkspace->public_id]];
    Http::fake(['*' => function () use (&$sub) {
        return Http::response($sub);
    }]);
    $screen = Livewire::test(Index::class)->set('gateway', 'razorpay')->call('choose', 'starter')->assertRedirect('https://rzp.io/i/x');
    expect(Billing::blocked())->not->toBeNull();
    Livewire::test(Index::class)->assertSee('Waiting for your approval');

    $sub['status'] = 'authenticated';
    $body = json_encode(['event' => 'subscription.authenticated', 'payload' => ['subscription' => ['entity' => ['id' => 'sub_r']]]]);
    $hook = fn ($sig) => $this->call('POST', '/webhooks/razorpay', server: ['HTTP_X_RAZORPAY_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], content: $body);
    $hook('bad')->assertBadRequest();
    $hook(hash_hmac('sha256', $body, 'rz_hook'))->assertNoContent();
    expect(Billing::blocked())->toBeNull();

    $sub = ['status' => 'active', 'current_end' => now()->addMonth()->getTimestamp()] + $sub;
    Livewire::test(Index::class)->call('refreshState')->call('cancel')->assertSee('Cancelled. It works until');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/sub_r/cancel') && $r['cancel_at_cycle_end'] === true);
    Livewire::test(Index::class)->call('refreshState');
    expect(Subscription::first()->ends_after_period)->toBeTrue();
});

it('keeps to the limits of the plan', function () {
    $owner = actAs(owner());
    billingOn();
    goodPlan();
    config(['billing.plans.starter.pages' => 1, 'billing.plans.starter.members' => 2, 'billing.plans.starter.sites' => 0]);

    Livewire::test(Members::class)->set('email', 'a@example.com')->call('invite')->assertHasNoErrors()
        ->set('email', 'b@example.com')->call('invite')->assertHasErrors('email')
        ->set('email', 'a@example.com')->call('invite')->assertHasNoErrors(); // the same person again
    Livewire::test(Sites::class)->set('kind', 'webhook')->set('url', 'https://93.184.216.34/hook')->call('connect')->assertHasErrors('url')->assertSee('no room for another website');

    expect(Billing::pagesLeft())->toBe(1);
    $page = new Page(['page_type_id' => makeType($owner)->id, 'values' => [], 'problems' => [], 'title' => 'T', 'url_path' => '/t/']);
    $page->forceFill(['status' => PageStatus::Queued])->save();
    expect(Billing::pagesLeft())->toBe(0)->and(WriteQueue::blocked())->toContain('used up');
    Livewire::test(PageIndex::class)->assertSee('used up')->assertSee('Billing');
});

it('cancels the plan before a workspace is deleted, and keeps it when that fails', function () {
    $owner = actAs(owner());
    billingOn();
    goodPlan();
    Http::fakeSequence()->push(['error' => ['message' => 'no']], 500)->push(['id' => 'sub_1', 'status' => 'canceled']);
    $delete = fn () => Livewire::test(Settings::class)->set('confirmName', 'Northwind Roofing')->call('deleteWorkspace');
    $delete()->assertHasErrors('confirmName');
    expect(Workspace::count())->toBe(1);
    $delete();
    expect(Workspace::count())->toBe(0);
    Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/subscriptions/sub_1'));
});
