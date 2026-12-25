<section class="faq" aria-labelledby="faq-h">
    <h2 id="faq-h">Questions people ask</h2>
    <div>
        @foreach ([
            ['Does Google accept pages written by an AI?', 'Google judges whether a page helps the reader, not who typed it. Many near-identical pages made only to rank are against its rules. That is why each page here needs facts of its own, is compared with the others, and is read by a person.'],
            ['Will my pages reach the top of Google?', 'Nobody can promise that. You see where each page stands, what people searched for, and which change to make next.'],
            ['Can it repair pages I already have?', 'On WordPress, yes: search titles and descriptions of any page or post. Texts can be rewritten on the pages made here. For everything else the report says what to do.'],
            ['Which websites does it work with?', 'WordPress, Webflow and Shopify. Any other system can receive pages through a signed webhook, and you can always download them as HTML files.'],
            ['Where do my texts and data go?', 'They are kept in your workspace. To write a page, its row and your instructions go to the AI service you connected, under your own account there.'],
            ['What happens to my pages if I stop?', 'Pages that are online stay on your website. You can still sign in, read everything and download your pages.'],
        ] as [$q, $a])
            <details><summary>{{ $q }}</summary><p>{{ $a }}</p></details>
        @endforeach
    </div>
</section>
