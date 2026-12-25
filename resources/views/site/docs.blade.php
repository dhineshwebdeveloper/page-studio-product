<x-layouts.site title="Guide | Intelligent Page Studio" description="How to set up page types, bring in data, connect an AI service and a website, publish pages and fix SEO problems." :mail="$mail">
    <div class="docs">
        <nav aria-label="Guide"><ul>
            @foreach (['start' => 'Your first page', 'types' => 'Page types', 'data' => 'Data', 'ai' => 'AI services', 'review' => 'Checks and approval', 'wordpress' => 'WordPress', 'webflow' => 'Webflow', 'shopify' => 'Shopify', 'webhook' => 'Any other website', 'seo' => 'SEO work', 'google' => 'Google results', 'team' => 'Team and roles', 'billing' => 'Billing'] as $id => $t)<li><a href="#{{ $id }}">{{ $t }}</a></li>@endforeach
        </ul></nav>
        <article class="prose">
            <h1>Guide</h1>
            <p class="lead">Everything you need to go from an empty workspace to pages that are online.</p>

            <h2 id="start">Your first page</h2>
            <ol><li>Create your account and name your company.</li><li>Under Page types, start from an example such as "service in a town" and make it active.</li><li>Under AI keys, add the key of your AI service.</li><li>Under Data, type one row by hand or bring in a sheet.</li><li>Open the page and press "Write this page". Read it, then approve it.</li><li>Under Websites, connect your website and publish.</li></ol>
            <p>Begin with one page. When you like it, write the rest.</p>

            <h2 id="types">Page types</h2>
            <p>A page type is the plan that all pages of one kind follow. It holds the fields each row must fill, the address pattern, the sections in their order, your instructions to the AI, and the rules.</p>
            <p>The address pattern uses fields in curly brackets, for example <code>/{service}-in-{city}/</code>. Two rows with the same address are the same page.</p>
            <p>Changing a page type does not change pages that were written before. Write them again to bring them up to date.</p>

            <h2 id="data">Data</h2>
            <p>The first row of your sheet or CSV file holds the column names. Each row under it becomes one page. You match the columns to the fields once, and the match is kept.</p>
            <p>A Google Sheet can be shared in two ways: "Anyone with the link" as Viewer, or, for a private sheet, with the email address of your Google service account (see Google results). For private sheets also turn on the Google Sheets API in your Google project.</p>
            <p>"Sync daily" reads the sheet every night. New rows are added and changed rows are updated. A row that is deleted from the sheet keeps its page.</p>

            <h2 id="ai">AI services</h2>
            <p>Texts are written on your own account with OpenAI, Anthropic, Google Gemini, OpenRouter, Mistral, Groq, DeepSeek, xAI, Together or Cerebras. "Custom" takes any service that speaks OpenAI's format. Keys are tried before they are saved, and stored encrypted.</p>

            <h2 id="review">Checks and approval</h2>
            <p>Each text is checked for numbers, times, guarantees and certificates that are not in the data, boasts, words you banned, lengths, and how much it repeats other pages. The AI gets two chances to correct what is wrong. What is left is shown beside the text.</p>
            <p>A row is written only when it holds enough facts of its own. The page type says how many.</p>
            <h3>Found by Google and AI assistants</h3>
            <p>Under Rules in a page type you choose what a page needs to be found: the search phrase in the title, the description and the first question, a short answer at the top, questions people really type into Google, and answers that belong to this town or product and to no other. You can also let the AI read each page a second time as a strict editor. That costs about one more request a page.</p>
            <p>You can correct a text by hand, ask the AI for a change in your own words, or put an older version back. A change to a page that is online goes online only after a new approval.</p>

            <h2 id="wordpress">WordPress</h2>
            <ol><li>Under Websites, download the Page Studio Connector plugin. In WordPress choose Plugins, Add new, Upload, and activate it.</li><li>In WordPress open your user profile and make an application password. The user must be an Editor or Administrator.</li><li>Enter the address, the user name and that password under Websites.</li></ol>
            <p>Permalinks must be set to "Post name". Titles and descriptions are also given to Yoast SEO or Rank Math when one of them is active. To fix older pages of your website, install the newest version of the plugin (1.3.0).</p>

            <h2 id="webflow">Webflow</h2>
            <ol><li>Make a CMS collection with a Rich text field. Its template page decides how your pages look.</li><li>Add plain text fields named "Meta title" and "Meta description", and use them in the SEO settings of the template page.</li><li>In Site settings, Apps &amp; integrations, make an API token that can read and write sites, pages and the CMS.</li><li>Under Websites choose Webflow, paste the token and choose the collection.</li></ol>
            <p>All other fields of the collection must be optional. For structured data add a multi-line plain text field "Schema", and put it into the custom code of the template between <code>&lt;script type="application/ld+json"&gt;</code> and <code>&lt;/script&gt;</code>.</p>

            <h2 id="shopify">Shopify</h2>
            <ol><li>In Shopify's Dev Dashboard make an app in the same organization as your store.</li><li>Give it the scope <code>write_online_store_pages</code> and install it on the store.</li><li>Under Websites choose Shopify and enter the store address, the client ID and the client secret.</li></ol>
            <p>Pages appear under <code>/pages/</code>. Publishing never writes over a page that was not made here. To let us fix SEO problems on other pages of the store as well, add the scopes <code>write_content</code>, <code>write_products</code> and <code>write_files</code>.</p>

            <h2 id="webhook">Any other website</h2>
            <p>A webhook sends each approved page as JSON to an address of yours. The event is <code>page.published</code>, <code>page.offline</code> or, when you connect, <code>ping</code>. Answer with a status from 200 to 299. You may answer <code>{"id": "…", "url": "…"}</code> to tell us where the page is.</p>
            <p>Check the signature before you trust a message:</p>
            <pre><code>$body = file_get_contents('php://input');
$time = $_SERVER['HTTP_X_PAGE_STUDIO_TIMESTAMP'];
$good = 'sha256='.hash_hmac('sha256', "$time.$body", $secret);

if (! hash_equals($good, $_SERVER['HTTP_X_PAGE_STUDIO_SIGNATURE'])
    || abs(time() - (int) $time) > 300) {
    http_response_code(401);
    exit;
}</code></pre>

            <h2 id="seo">SEO work</h2>
            <p>Under SEO press "Check my website". Up to {{ number_format(config('studio.seo_pages')) }} pages are read, starting with your sitemap. The report lists missing, long or repeated titles and descriptions, missing headings, images without a description, broken pages and links, and pages hidden from Google. It also finds links that take a detour, pages without any link to them, pages that are nearly the same, pages shut out by robots.txt, slow answers, missing phone or language settings, and a home page that does not say who the company is.</p>
            <p><b>Links.</b> On a connected website we can take out or correct broken links, and turn words on related pages into links to a forgotten page. You see each change before you approve it, and can take it back. Links in menus, footers and page builders such as Elementor have to be changed there.</p>
            <p><b>Searches.</b> With Search Console connected you see the searches of your whole website: close to the top, losing, winning. With Semrush or Ahrefs you can name up to three competitors and see what only they are found for. Follow up to 200 searches; their place is written down with every check.</p>
            <p><b>Content plan.</b> The AI groups these real searches into pages to make or improve, each with headings, questions and the facts only you can add. "Start this page" fills the brief into a new page of the type "Article or guide". A search that is not in your data cannot get into the plan.</p>
            <p><b>Your company.</b> Under Settings write your name, address and phone as in your Google Business Profile. We put them on your WordPress home page in the format search engines read, after you approve it. That needs a WordPress Administrator. </p>
            <p><b>Image texts.</b> The AI looks at each image without a description and writes one. This needs an AI model that can see pictures. You read the texts next to the images before they go online.</p>
            <p><b>Advisor.</b> The AI reads your numbers, your main pages and the official news of Google and Bing, and lists what to do next, each step with its reason. It changes nothing itself. Under the list you see each Google ranking update with your clicks before and after it. Switch it on to get new advice every Monday.</p>
            <p><b>AI answers.</b> Write up to {{ \App\Seo\AiAnswers::QUESTIONS }} questions your customers ask. We put them to ChatGPT and Claude on your own keys, with web search, and show whether they name you, whom they name instead, and which websites they rely on. Questions without you go into the next content plan. From Search Console you see how often Google showed you in its own AI answers. Google says no special files or markup are needed for that: what helps are pages it may read, with first-hand facts and a clear answer at the start. So that is what we check and write.</p>
            <p><b>Google Maps.</b> With a Google Maps key of your own we measure your place for up to {{ \App\Seo\MapCheck::TERMS }} searches from nine points around you, and compare your Business Profile with your details. Changing the profile and answering reviews is still done at Google.</p>
            <p><b>Links from other websites.</b> With Semrush or Ahrefs we list websites that link to your competitors but not to you. You write to them yourself; we keep the list and notice when a link appears.</p>
            <p><b>Report.</b> One page with the health of the website, visitors from Google, what was solved and what comes next. Print it, save it as a PDF, or send it by email to up to five people on the first of each month. The health number is our own; Google does not use it.</p>
            <p>Press "Let the AI write the fixes" to get a proposal for each problem it can solve. An owner or admin approves. The change goes online, and the live page is opened again until the new text is seen. A page that should rise in Google is watched for four weeks, with its place before and after.</p>
            <p>What the AI can fix: search titles and descriptions of pages made here and of other pages on a connected website, links and image texts there, and the whole text of pages made here. In WordPress this works on any page or post, in Shopify on products, collections, pages and blog posts, in Webflow on CMS items; fixed Webflow pages get only a new title and description. The report says what to do about the rest.</p>
            <p>Under "Tools and schedule" you can connect Semrush (an API key of version 4) and Ahrefs, and let the check run every Monday.</p>

            <h2 id="google">Google results</h2>
            <p>Make a service account in Google Cloud, turn on the Search Console API, and download its JSON key. In Search Console add the account's email address as a user of your property. Then paste the key file under Google results. Clicks, views and places arrive every night.</p>
            <p>Speed is measured with Google PageSpeed. It needs an API key of its own.</p>

            <h2 id="team">Team and roles</h2>
            <ul><li><b>Owner:</b> everything, also billing and deleting the workspace.</li><li><b>Admin:</b> everything except billing and deleting.</li><li><b>Editor:</b> data, writing and correcting. Cannot approve or publish.</li><li><b>Viewer:</b> reads only.</li></ul>

            <h2 id="billing">Billing</h2>
            <p>@if ($paid) The owner chooses a plan under Billing. The first {{ $months }} months are free. Without a plan you can still read, correct and download everything. @else Payments are not switched on yet. Everything is free to use. @endif</p>
        </article>
    </div>
</x-layouts.site>
