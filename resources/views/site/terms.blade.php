<x-layouts.site title="Terms of service | Intelligent Page Studio" description="The terms for using Intelligent Page Studio." :draft="! $legal" :mail="$mail">
    <article class="prose alone">
        <h1>Terms of service</h1>
        @unless ($legal)<p class="flag">This is a draft. The company behind the service, its address and the law that applies still have to be filled in, and a lawyer should read it before the service is sold.</p>@endunless
        <h2>Who we are</h2><p>Intelligent Page Studio ("the service") is run by {{ $legal ?: '[company name]' }}, {{ config('studio.legal_address') ?: '[address]' }}. @if ($mail) Write to <a href="mailto:{{ $mail }}">{{ $mail }}</a>. @endif</p>
        <h2>Your account</h2><p>You use the service for a business. You keep your password secret and are responsible for what the people you invite do in your workspace.</p>
        <h2>Your data and your pages</h2><p>What you bring in and the pages made from it stay yours. You allow us to store and process them to run the service for you. You make sure that you may use the data and that what you publish is true and lawful.</p>
        <h2>Texts written by an AI</h2><p>An AI can be wrong. The checks in the service find many mistakes, not all. You read and approve each page and each SEO fix before it goes online, and you are responsible for what is published.</p>
        <h2>Other services</h2><p>You connect your own accounts with AI services, website systems, Google, Semrush, Ahrefs and others. Their terms and prices apply between you and them. We are not responsible when they change or stop.</p>
        <h2>What is not allowed</h2><p>Do not use the service to mislead people, to copy others' work, to publish many pages of no use to readers, to break the law, or to attack this or any other system.</p>
        <h2>Search results</h2><p>We do not promise a place in Google or any other search engine, nor a number of visitors.</p>
        <h2>Price and trial</h2><p>The first {{ $months }} months are free. After that the price of the plan you chose is charged each month in advance until you cancel. You can cancel at any time; the plan then runs to the end of the paid month. The billing screen shows your plan and its next payment.</p>
        <h2>Ending</h2><p>You can delete your workspace at any time. We may close an account that breaks these terms, after a warning where that is reasonable.</p>
        <h2>Liability</h2><p>[To be written by a lawyer for the country of the company.]</p>
        <h2>Changes and law</h2><p>We tell you by email about important changes at least 30 days ahead. The law of [country] applies.</p>
    </article>
</x-layouts.site>
