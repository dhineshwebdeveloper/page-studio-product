<div @if ($sub && ! $sub->is_good && $sub->pay_url) wire:poll.15s="refreshState" @endif>
    @php $date = fn ($d) => $d?->timezone($tz)->format('j M Y'); @endphp
    <div class="title-row"><div><h1>Billing</h1><p class="sub">
        @if (! $isOn) Payments are not switched on. Everything is free to use.
        @elseif ($sub?->is_good) Your plan, and what you used this month.
        @elseif ($trialEnd) Choose a plan. It is free until {{ $date($trialEnd) }}, and you can cancel before then without paying.
        @else Choose a plan to go on writing and publishing. @endif
    </p></div></div>
    @error('plan')<p class="notice" role="alert" style="margin-bottom:16px">{{ $message }}</p>@enderror

    @if ($sub?->is_good)
        <div class="settings-row" style="padding-top:8px">
            <div><h2>Your plan</h2><p class="desc">
                @if ($sub->ends_after_period) Cancelled. It works until {{ $date($sub->period_ends_at ?? $sub->trial_ends_at) }}.
                @elseif ($sub->trial_ends_at?->isFuture()) Free until {{ $date($sub->trial_ends_at) }}. The first payment is on that day.
                @elseif (in_array($sub->status, ['past_due', 'pending'], true)) The last payment failed. Check your card, or the plan stops.
                @else The next payment is on {{ $date($sub->period_ends_at) }}. @endif
            </p></div>
            <div class="settings-panel">
                <h3 style="font-weight:600;font-size:16px">{{ $plan['name'] ?? 'Active plan' }}</h3>
                @if ($plan)
                    <dl class="data-list" style="margin-top:12px">
                        @foreach (['pages' => 'Pages written this month', 'members' => 'Team members and invites', 'sites' => 'Websites'] as $k => $label)
                            <div><dt>{{ $label }}</dt><dd class="num">{{ number_format($used[$k]) }} of {{ number_format($plan[$k]) }}</dd></div>
                        @endforeach
                    </dl>
                @endif
                @if ($canPay)
                    <div class="actions">
                        @unless ($sub->ends_after_period)<button type="button" class="btn danger" wire:click="cancel" wire:confirm="Cancel this plan?{{ $sub->gateway === 'razorpay' && $sub->status !== 'active' ? ' Writing and publishing stop now.' : ' It works until the end of the period.' }}">Cancel plan</button>@endunless
                        @if ($sub->gateway === 'stripe')<button type="button" class="btn primary" wire:click="manage" wire:loading.attr="disabled">Card, plan and invoices</button>@endif
                    </div>
                @endif
            </div>
        </div>
    @elseif ($isOn)
        @if ($sub?->pay_url)
            <p class="notice" style="margin-bottom:16px">Waiting for your approval at Razorpay. <a href="{{ $sub->pay_url }}" style="text-decoration:underline;font-weight:500">Open the payment page</a>
                @if ($canPay)<button type="button" class="text-action" style="margin-left:8px;text-decoration:underline" wire:click="refreshState">I have approved it</button>@endif</p>
        @endif
        @if (count($gateways) > 1)
            <div class="field" style="max-width:360px;margin-bottom:20px"><label for="b-way">Pay with</label>
                <select id="b-way" class="input" wire:model.live="gateway">@foreach ($gateways as $k => $g)<option value="{{ $k }}">{{ $g->label() }}</option>@endforeach</select></div>
        @endif
        <div class="table-wrap">
            <table class="data stack">
                <thead><tr><th>Plan</th><th class="n">Pages a month</th><th class="n">Team</th><th class="n">Websites</th><th class="n">Price a month</th><th class="n"><span class="sr-only">Choose</span></th></tr></thead>
                <tbody>
                @foreach ($plans as $key => $p)
                    @php $price = $p[$gateway === 'razorpay' ? 'inr' : 'usd']; @endphp
                    <tr wire:key="plan-{{ $key }}">
                        <td style="font-weight:500">{{ $p['name'] }}</td><td class="n num">{{ number_format($p['pages']) }}</td><td class="n num">{{ $p['members'] }}</td><td class="n num">{{ $p['sites'] }}</td>
                        <td class="n num">{{ $price ? ($gateway === 'razorpay' ? '₹' : '$').$price : 'Shown before you pay' }}</td>
                        <td class="n">@if ($canPay)<button type="button" class="btn {{ $loop->first ? 'primary' : '' }}" wire:click="choose('{{ $key }}')" wire:loading.attr="disabled" @disabled(! $p[$gateway])>Choose {{ $p['name'] }}</button>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @unless ($canPay)<p class="hint" style="margin-top:12px">Only the owner can choose a plan.</p>@endunless
    @endif
</div>
