<x-layouts.site title="Pricing | Intelligent Page Studio" description="Three plans by the number of pages you write in a month. The first {{ $months }} months are free." :mail="$mail">
    <section class="plain">
        <h1>Pay by pages written</h1>
        <p class="lead">Every plan has every feature. They differ in how much you write, who joins and how many websites you connect. The first {{ $months }} months are free.</p>
        <div class="scroll"><table class="plans">
            <thead><tr><td></td>@foreach ($plans as $p)<th scope="col">{{ $p['name'] }}</th>@endforeach</tr></thead>
            <tbody>
                <tr><th scope="row">Pages the AI writes in a month</th>@foreach ($plans as $p)<td>{{ number_format($p['pages']) }}</td>@endforeach</tr>
                <tr><th scope="row">People in the team</th>@foreach ($plans as $p)<td>{{ $p['members'] }}</td>@endforeach</tr>
                <tr><th scope="row">Websites</th>@foreach ($plans as $p)<td>{{ $p['sites'] }}</td>@endforeach</tr>
                <tr><th scope="row">Price a month</th>@foreach ($plans as $p)<td>@if ($p['usd'])<b>${{ $p['usd'] }}</b>@endif @if ($p['inr'])<b>₹{{ $p['inr'] }}</b> in India @endif @if (! $p['usd'] && ! $p['inr']){{ $paid ? 'Not open yet' : 'Free for now' }} @endif</td>@endforeach</tr>
            </tbody>
        </table></div>
        <p>@if ($paid) You add a card or approve a payment at the start. Nothing is charged for {{ $months }} months, and you can cancel before then. @else Payments are not switched on yet, so there is nothing to pay and no limit on what you use. Prices will be shown here before anything is charged. @endif</p>
        <p>Your AI service, Semrush and Ahrefs bill you directly for what you use there.</p>
        <p><a class="button big" href="{{ route('register') }}">Start free</a></p>
    </section>
    @include('site.faq')
</x-layouts.site>
