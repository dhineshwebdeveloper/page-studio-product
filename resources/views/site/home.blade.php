<x-layouts.site title="Intelligent Page Studio: web pages from your own data" description="Turn each row of your spreadsheet into a checked page on your own website. The AI writes from your facts, a person approves, SEO problems get fixed." :mail="$mail">
    <section class="hero">
        <h1><span>One row</span> <span>becomes one page</span></h1>
        <div class="hero-foot">
            <p>Intelligent Page Studio writes a web page from each row of your spreadsheet, checks it against your facts, and puts it on your website once a person says yes.</p>
            <a class="button big sun" href="{{ route('register') }}">Start free</a>
        </div>

        <div class="maker" data-ui>
            <form class="maker-row" onsubmit="return false" aria-label="A row of your spreadsheet. Type in it and the page below follows.">
                <label><span>Service</span><input data-cell="service" value="Boiler repair" maxlength="40" autocomplete="off" spellcheck="false"></label>
                <label><span>Town</span><input data-cell="town" value="Leeds" maxlength="30" autocomplete="off" spellcheck="false"></label>
                <label class="wide"><span>Local fact</span><input data-cell="fact" value="Hard water leaves limescale in many boilers here" maxlength="90" autocomplete="off" spellcheck="false"></label>
                <label><span>Reply time</span><input data-cell="time" value="usually the same day" maxlength="40" autocomplete="off" spellcheck="false"></label>
            </form>
            <div class="maker-page">
                <p class="maker-url">yourcompany.com<b data-put="path">/boiler-repair-in-leeds/</b></p>
                <div class="maker-body">
                    <p class="maker-title"><mark data-put="service">Boiler repair</mark> in <mark data-put="town">Leeds</mark></p>
                    <p data-line="fact">What we know from working here: <mark data-put="fact">Hard water leaves limescale in many boilers here</mark>.</p>
                    <p data-line="time">When you write to us, we answer <mark data-put="time">usually the same day</mark>.</p>
                </div>
                <p class="maker-state" data-state="ok" role="status"><span data-put="state">Written. Waits for a person to approve it.</span></p>
            </div>
            <div class="maker-picks" role="group" aria-label="Other rows"><button type="button" data-row="Boiler repair|Leeds|Hard water leaves limescale in many boilers here|usually the same day" aria-pressed="true">Row 2: Leeds</button><button type="button" data-row="Roof cleaning|York|Moss grows on the north side of many old roofs|within two working days" aria-pressed="false">Row 3: York</button><button type="button" data-row="Piano lessons|Bath||on Mondays and Thursdays" aria-pressed="false">Row 4: Bath, fact missing</button></div>
        </div>
    </section>

    <section class="stages" id="how" aria-labelledby="how-h">
        <h2 id="how-h">From spreadsheet to website</h2>
        <ol>
            @foreach ([
                ['data', 'Bring your rows', 'Connect a Google Sheet or upload a CSV file. You say which column is the town, the price or the opening hours. The sheet can be read again every night.', 'The data screen: columns of a file matched to the fields of a page.'],
                ['write', 'The AI writes', 'Each page follows the plan you set: its sections, its tone, the words you never use. It works through your own AI account.', 'A page type: the plan every page follows.'],
                ['check', 'You decide', 'What breaks a rule is listed beside the text. Correct it, send it back with a note, or approve it. Nothing goes online by itself.', 'A written page with its checks and the approve button.'],
                ['online', 'It goes online', 'Approved pages appear on your WordPress, Webflow or Shopify website, under the address you planned.', 'The connected websites.'],
            ] as [$img, $h, $p, $alt])
                <li class="chapter c{{ $loop->index }}"><div><h3>{{ $h }}</h3><p>{{ $p }}</p></div><img src="{{ asset("site/$img.webp") }}" width="1200" height="1000" alt="{{ $alt }}" loading="lazy"></li>
            @endforeach
        </ol>
    </section>

    <section class="seo" aria-labelledby="seo-h">
        <h2 id="seo-h">SEO work that gets finished</h2>
        <figure><img src="{{ asset('site/seo.webp') }}" width="2000" height="1100" loading="lazy" alt="A fix waiting for approval: the search title and description now, and the new ones."></figure>
        <div class="seo-steps">
            <p><b>Found.</b> Your whole website is read: titles, descriptions, headings, broken links, pages hidden from Google. Search Console, Semrush and Ahrefs add what people search for.</p>
            <p><b>Written.</b> The AI writes the new title, description or text. You see the old one and the new one side by side.</p>
            <p><b>Approved.</b> The owner says yes, and only then it goes online.</p>
            <p><b>Proven.</b> The live page is opened again. If the change is not there, you are told why.</p>
        </div>
    </section>

    <section class="rows" aria-labelledby="rows-h">
        <h2 id="rows-h">Made for careful companies</h2>
        <div class="row-item"><div><h3>Only your facts</h3><p>A delivery time, guarantee or certificate that is not in your row is flagged before you read the page.</p></div><img src="{{ asset('site/issues.webp') }}" width="900" height="600" loading="lazy" alt="Checks beside a page: a time and a warranty that are not in the data must be fixed."></div>
        <div class="row-item"><div><h3>No near-copies</h3><p>Every page is compared with the others of its kind. You set how much may be the same.</p></div><img src="{{ asset('site/rules.webp') }}" width="900" height="600" loading="lazy" alt="The rules of a page type."></div>
        <div class="row-item"><div><h3>Your own AI account</h3><p>Use OpenAI, Claude, Gemini, seven more services, or a server of your own. You pay them directly and can change at any time.</p></div><img src="{{ asset('site/ai.webp') }}" width="900" height="600" loading="lazy" alt="Adding an AI service."></div>
        <div class="row-item"><div><h3>Roles for a team</h3><p>Editors write and correct. Owners and admins approve and publish. Viewers only look. Every step is in the activity list.</p></div><img src="{{ asset('site/team.webp') }}" width="900" height="600" loading="lazy" alt="Team members with their roles."></div>
        <div class="row-item"><div><h3>Numbers you can show</h3><p>Visitors from Google, solved problems, your place on Google Maps, and whether ChatGPT and Claude name you. The report prints, or goes out by email each month.</p></div><img src="{{ asset('site/report.webp') }}" width="900" height="600" loading="lazy" alt="The SEO report with clicks per day and the health of the website."></div>
    </section>

    <section class="offer" aria-labelledby="offer-h">
        <h2 id="offer-h">The first {{ $months }} months are free</h2>
        <div class="offer-foot">
            <p>@if ($paid) You add a card at the start. Nothing is charged for {{ $months }} months, and you can cancel before then. @else There is nothing to pay now, and no card is asked for. @endif Your AI account and SEO tools are billed by those companies.</p>
            <span><a class="button big" href="{{ route('register') }}">Start free</a><a class="quiet" href="{{ route('pricing') }}">Compare the plans</a></span>
        </div>
    </section>

    @include('site.faq')
</x-layouts.site>
