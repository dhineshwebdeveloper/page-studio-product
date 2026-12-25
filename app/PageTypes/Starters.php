<?php

namespace App\PageTypes;

/**
 * Ready-made page types a company starts from. Each one is a complete, valid page type
 * (PageTypeSchema::normalize accepts it as it is) with examples, so the preview shows a real page.
 */
class Starters
{
    /** @return array<string, array{name: string, summary: string, data: array}> */
    public static function all(): array
    {
        return [
            'service_city' => [
                'name' => 'Service in a city',
                'summary' => 'One page per service and city, for businesses that work on site: "Boiler repair in Leeds".',
                'data' => self::serviceCity(),
            ],
            'product_city' => [
                'name' => 'Product in a city',
                'summary' => 'One page per product and city, for makers and suppliers that deliver: "Steel doors in Bristol".',
                'data' => self::productCity(),
            ],
            'product_industry' => [
                'name' => 'Product for an industry',
                'summary' => 'One page per product and the industry that uses it: "Cold room panels for dairy plants".',
                'data' => self::productIndustry(),
            ],
            'guide' => [
                'name' => 'Article or guide',
                'summary' => 'One page per subject that people search for: "What a new boiler costs". The content plan uses it.',
                'data' => self::guide(),
            ],
            'blank' => [
                'name' => 'Start from blank',
                'summary' => 'Two fields and one section. Build the rest yourself.',
                'data' => self::blank(),
            ],
        ];
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key]['data'] ?? null;
    }

    private static function faq(int $items = 6): array
    {
        return [
            'key' => 'faqs', 'heading' => 'Questions people ask', 'kind' => 'faq', 'min_words' => 0, 'max_words' => 0, 'items' => $items,
            'instructions' => 'Real questions a buyer asks before they call. Answer each in 2 to 4 sentences, only from DATA and general knowledge of the trade. Never invent prices, dates or guarantees.',
        ];
    }

    private static function serviceCity(): array
    {
        return [
            'name' => 'Service in a city',
            'description' => 'Local service pages, one per service and city.',
            'status' => 'draft',
            'url_pattern' => '/{service}-in-{city}/',
            'fields' => [
                ['key' => 'service', 'label' => 'Service', 'type' => 'text', 'required' => true, 'is_fact' => false, 'hint' => 'What you do, as customers say it.', 'example' => 'Boiler repair'],
                ['key' => 'city', 'label' => 'City', 'type' => 'text', 'required' => true, 'is_fact' => false, 'hint' => '', 'example' => 'Leeds'],
                ['key' => 'areas', 'label' => 'Areas covered', 'type' => 'text', 'required' => false, 'is_fact' => false, 'hint' => 'Districts or postcodes you really cover.', 'example' => 'Headingley, Chapel Allerton, Roundhay, LS1 to LS17'],
                ['key' => 'local_facts', 'label' => 'Local facts', 'type' => 'list', 'required' => true, 'is_fact' => true, 'hint' => 'Checked facts about this city that matter for the service. One per line.', 'example' => "Many homes in Headingley are Victorian terraces with older heating systems\nHard water across parts of Leeds causes limescale in boilers"],
                ['key' => 'service_facts', 'label' => 'Service facts', 'type' => 'list', 'required' => false, 'is_fact' => true, 'hint' => 'What is true about how you do this service. One per line.', 'example' => "Gas Safe registered engineers\nCall-out charge is included in the repair price"],
                ['key' => 'response_time', 'label' => 'Usual response time', 'type' => 'text', 'required' => false, 'is_fact' => true, 'hint' => 'Only if you can keep it. Leave empty and pages will not mention timing.', 'example' => 'usually the same or next working day'],
            ],
            'seo' => [
                'h1_pattern' => '{service} in {city}',
                'title_pattern' => '{service} in {city} | {company}',
                'description_hint' => 'Say what the service is, where it is offered and one concrete reason to call. No hype.',
                'keyword_pattern' => '{service} in {city}',
                'title_max' => 60, 'description_max' => 155,
            ],
            'sections' => [
                ['key' => 'short', 'heading' => 'In short', 'kind' => 'text', 'min_words' => 45, 'max_words' => 60, 'items' => 0, 'instructions' => 'One paragraph that answers a person who searches for {service} in {city}: what {company} does there and the one or two facts from DATA that matter most.'],
                ['key' => 'intro', 'heading' => '{service} in {city}', 'kind' => 'text', 'min_words' => 120, 'max_words' => 180, 'items' => 0, 'instructions' => 'Open with what the customer needs and how you help in {city}. Mention the areas covered. Use at least one local fact.'],
                ['key' => 'local', 'heading' => 'Working in {city}', 'kind' => 'text', 'min_words' => 150, 'max_words' => 220, 'items' => 0, 'instructions' => 'How the local facts change the job: homes, buildings, water, access. Only use facts from DATA.'],
                ['key' => 'process', 'heading' => 'How the job works', 'kind' => 'list', 'min_words' => 0, 'max_words' => 0, 'items' => 5, 'instructions' => 'The steps from first call to finished job, one short sentence each. Mention timing only as given in DATA, with "usually".'],
                ['key' => 'why', 'heading' => 'Why customers in {city} choose {company}', 'kind' => 'list', 'min_words' => 0, 'max_words' => 0, 'items' => 4, 'instructions' => 'Concrete reasons taken from the service facts. No superlatives.'],
                self::faq(6),
            ],
            'writing' => [
                'about' => '',
                'voice' => 'Plain, specific and friendly, like a good tradesperson explaining a job. Short sentences. No marketing hype.',
                'audience' => 'Home owners and landlords who need the job done and want to know what to expect.',
                'language' => 'English',
                'extra' => '',
            ],
            'rules' => array_merge(PageTypeSchema::defaultRules(), ['min_words' => 650, 'facts_required' => 2, 'about_field' => 'city']),
        ];
    }

    private static function productCity(): array
    {
        return [
            'name' => 'Product in a city',
            'description' => 'Product pages for each city you deliver to.',
            'status' => 'draft',
            'url_pattern' => '/{product}-in-{city}/',
            'fields' => [
                ['key' => 'product', 'label' => 'Product', 'type' => 'text', 'required' => true, 'is_fact' => false, 'hint' => '', 'example' => 'Steel security doors'],
                ['key' => 'city', 'label' => 'City', 'type' => 'text', 'required' => true, 'is_fact' => false, 'hint' => '', 'example' => 'Bristol'],
                ['key' => 'product_facts', 'label' => 'Product facts', 'type' => 'list', 'required' => true, 'is_fact' => true, 'hint' => 'Sizes, materials, options, standards it really meets. One per line.', 'example' => "Made to measure from 1.5 mm galvanised steel\nAvailable in any RAL colour\nTested to LPS 1175 SR2"],
                ['key' => 'local_facts', 'label' => 'Local facts', 'type' => 'list', 'required' => true, 'is_fact' => true, 'hint' => 'Checked facts about the city and its buyers. One per line.', 'example' => "Avonmouth and Severnside hold many warehouses and logistics sites\nBristol has a large stock of shops with rear service doors"],
                ['key' => 'delivery', 'label' => 'Delivery', 'type' => 'text', 'required' => false, 'is_fact' => true, 'hint' => 'Only what you can keep. Leave empty and pages will not mention delivery times.', 'example' => 'usually 3 to 4 weeks from order, delivered and fitted'],
            ],
            'seo' => [
                'h1_pattern' => '{product} in {city}',
                'title_pattern' => '{product} in {city} | {company}',
                'description_hint' => 'Name the product, the city and one fact that helps a buyer choose. No hype.',
                'keyword_pattern' => '{product} in {city}',
                'title_max' => 60, 'description_max' => 155,
            ],
            'sections' => [
                ['key' => 'short', 'heading' => 'In short', 'kind' => 'text', 'min_words' => 45, 'max_words' => 60, 'items' => 0, 'instructions' => 'One paragraph that answers a person who searches for {product} in {city}: what {company} supplies there and the one or two facts from DATA that matter most.'],
                ['key' => 'intro', 'heading' => '{product} for {city}', 'kind' => 'text', 'min_words' => 120, 'max_words' => 180, 'items' => 0, 'instructions' => 'Who in {city} buys this product and why. Use one local fact and one product fact.'],
                ['key' => 'local', 'heading' => 'Where it is used in {city}', 'kind' => 'text', 'min_words' => 150, 'max_words' => 220, 'items' => 0, 'instructions' => 'Kinds of buildings and buyers in {city} that use the product, from the local facts.'],
                ['key' => 'options', 'heading' => 'Options and sizes', 'kind' => 'list', 'min_words' => 0, 'max_words' => 0, 'items' => 5, 'instructions' => 'Only options listed in the product facts.'],
                ['key' => 'ordering', 'heading' => 'Ordering and delivery', 'kind' => 'text', 'min_words' => 80, 'max_words' => 140, 'items' => 0, 'instructions' => 'How to order. Mention delivery time only as written in DATA, with "usually".'],
                self::faq(6),
            ],
            'writing' => [
                'about' => '',
                'voice' => 'Clear and practical, for buyers who compare suppliers. Short sentences. No marketing hype.',
                'audience' => 'Facility managers, builders and business owners.',
                'language' => 'English',
                'extra' => '',
            ],
            'rules' => array_merge(PageTypeSchema::defaultRules(), ['min_words' => 650, 'facts_required' => 2, 'about_field' => 'city']),
        ];
    }

    private static function productIndustry(): array
    {
        return [
            'name' => 'Product for an industry',
            'description' => 'One page per product and the industry that uses it.',
            'status' => 'draft',
            'url_pattern' => '/{product}-for-{industry}/',
            'fields' => [
                ['key' => 'product', 'label' => 'Product', 'type' => 'text', 'required' => true, 'is_fact' => false, 'hint' => '', 'example' => 'Cold room panels'],
                ['key' => 'industry', 'label' => 'Industry', 'type' => 'text', 'required' => true, 'is_fact' => false, 'hint' => '', 'example' => 'dairy plants'],
                ['key' => 'industry_needs', 'label' => 'What the industry needs', 'type' => 'list', 'required' => true, 'is_fact' => true, 'hint' => 'Real needs and rules of this industry. One per line.', 'example' => "Milk is kept between 2 and 4 °C after collection\nWalls must be washable with food-safe cleaners"],
                ['key' => 'product_facts', 'label' => 'Product facts', 'type' => 'list', 'required' => true, 'is_fact' => true, 'hint' => 'What the product really does. One per line.', 'example' => "Panels from 60 to 150 mm thick\nFood-grade coated steel on both faces"],
                ['key' => 'projects', 'label' => 'Projects', 'type' => 'long_text', 'required' => false, 'is_fact' => true, 'hint' => 'Real projects you can name. Leave empty if none.', 'example' => ''],
            ],
            'seo' => [
                'h1_pattern' => '{product} for {industry}',
                'title_pattern' => '{product} for {industry} | {company}',
                'description_hint' => 'Name the product and the industry need it meets. No hype.',
                'keyword_pattern' => '{product} for {industry}',
                'title_max' => 60, 'description_max' => 155,
            ],
            'sections' => [
                ['key' => 'short', 'heading' => 'In short', 'kind' => 'text', 'min_words' => 45, 'max_words' => 60, 'items' => 0, 'instructions' => 'One paragraph that answers a person who searches for {product} for {industry}: what they need and the one or two facts from DATA that matter most.'],
                ['key' => 'problem', 'heading' => 'What {industry} need from {product}', 'kind' => 'text', 'min_words' => 140, 'max_words' => 200, 'items' => 0, 'instructions' => 'The needs and rules of the industry, from DATA.'],
                ['key' => 'fit', 'heading' => 'How the product meets them', 'kind' => 'list', 'min_words' => 0, 'max_words' => 0, 'items' => 5, 'instructions' => 'Match each need to a product fact. Never claim a standard that is not in DATA.'],
                ['key' => 'choosing', 'heading' => 'Choosing the right specification', 'kind' => 'text', 'min_words' => 120, 'max_words' => 180, 'items' => 0, 'instructions' => 'What to decide and why. Give no recommendation that DATA does not support.'],
                self::faq(6),
            ],
            'writing' => [
                'about' => '',
                'voice' => 'Expert but plain, for engineers and owners. No marketing hype.',
                'audience' => 'Plant owners, engineers and contractors in the industry.',
                'language' => 'English',
                'extra' => '',
            ],
            'rules' => array_merge(PageTypeSchema::defaultRules(), ['min_words' => 600, 'facts_required' => 2]),
        ];
    }

    /** Fields that the briefs of the content plan fill: see fromIdea(). */
    private static function guide(): array
    {
        return [
            'name' => 'Article or guide',
            'description' => 'One page per subject, planned from real searches.',
            'status' => 'draft',
            'url_pattern' => '/{topic}/',
            'fields' => [
                ['key' => 'topic', 'label' => 'Title', 'type' => 'text', 'required' => true, 'is_fact' => false, 'hint' => 'The subject of the page, as a reader would put it.', 'example' => 'What a new boiler costs'],
                ['key' => 'search', 'label' => 'Main search', 'type' => 'text', 'required' => true, 'is_fact' => false, 'hint' => 'What people type into Google to find this page.', 'example' => 'new boiler cost'],
                ['key' => 'points', 'label' => 'Points to cover', 'type' => 'list', 'required' => true, 'is_fact' => false, 'hint' => 'One per line.', 'example' => "What the price is made of\nHow the size of the home changes it\nWhat fitting adds"],
                ['key' => 'questions', 'label' => 'Questions to answer', 'type' => 'list', 'required' => false, 'is_fact' => false, 'hint' => 'One per line.', 'example' => "How long does fitting take?\nCan I keep my old radiators?"],
                ['key' => 'facts', 'label' => 'Your facts', 'type' => 'list', 'required' => true, 'is_fact' => true, 'hint' => 'Prices, experience, numbers and examples only you have. One per line. The page says nothing that is not here or general knowledge.', 'example' => "A new combi boiler with fitting costs from £2,200 with us\nWe fitted 140 boilers in the last year"],
            ],
            'seo' => [
                'h1_pattern' => '{topic}',
                'title_pattern' => '{topic} | {company}',
                'description_hint' => 'Answer the main search in one plain sentence and say what else the page tells.',
                'keyword_pattern' => '{search}',
                'title_max' => 60, 'description_max' => 155,
            ],
            'sections' => [
                ['key' => 'short', 'heading' => 'In short', 'kind' => 'text', 'min_words' => 50, 'max_words' => 90, 'items' => 0, 'instructions' => 'Answer the main search at once, with the most useful fact from DATA.'],
                ['key' => 'detail', 'heading' => 'What you should know', 'kind' => 'text', 'min_words' => 300, 'max_words' => 600, 'items' => 0, 'instructions' => 'Take the points to cover one after another, at least one paragraph for each. Support them with the facts from DATA.'],
                ['key' => 'steps', 'heading' => 'What to do next', 'kind' => 'list', 'min_words' => 0, 'max_words' => 0, 'items' => 4, 'instructions' => 'Practical steps for the reader, one short sentence each. The last one is how to reach {company}.'],
                array_merge(self::faq(5), ['instructions' => 'Begin with the questions in DATA. Answer each in 2 to 4 sentences, only from DATA and general knowledge of the trade. Never invent prices, dates or guarantees.']),
            ],
            'writing' => [
                'about' => '',
                'voice' => 'Plain, specific and friendly, like an expert who explains it to a customer. Short sentences. No marketing hype.',
                'audience' => 'People who search for this subject and want a straight answer.',
                'language' => 'English',
                'extra' => '',
            ],
            'rules' => array_merge(PageTypeSchema::defaultRules(), ['min_words' => 550, 'facts_required' => 2]),
        ];
    }

    /** The data a brief of the content plan gives for this page type. The facts stay open: only the company knows them. */
    public static function fromIdea(string $title, array $brief): array
    {
        return ['topic' => $title, 'search' => $brief['searches'][0]['term'] ?? '', 'points' => implode("\n", $brief['sections'] ?? []), 'questions' => implode("\n", $brief['questions'] ?? [])];
    }

    private static function blank(): array
    {
        return [
            'name' => 'New page type',
            'description' => '',
            'status' => 'draft',
            'url_pattern' => '/{topic}-in-{place}/',
            'fields' => [
                ['key' => 'topic', 'label' => 'Topic', 'type' => 'text', 'required' => true, 'is_fact' => false, 'hint' => '', 'example' => ''],
                ['key' => 'place', 'label' => 'Place', 'type' => 'text', 'required' => true, 'is_fact' => false, 'hint' => '', 'example' => ''],
            ],
            'seo' => array_merge(PageTypeSchema::defaultSeo(), ['h1_pattern' => '{topic} in {place}', 'title_pattern' => '{topic} in {place} | {company}', 'keyword_pattern' => '{topic} in {place}']),
            'sections' => [
                ['key' => 'intro', 'heading' => '{topic} in {place}', 'kind' => 'text', 'min_words' => 120, 'max_words' => 200, 'items' => 0, 'instructions' => ''],
            ],
            'writing' => PageTypeSchema::defaultWriting(),
            'rules' => array_merge(PageTypeSchema::defaultRules(), ['facts_required' => 0]),
        ];
    }
}
