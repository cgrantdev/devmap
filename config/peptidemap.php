<?php

use App\Content\EducationalContentPublisher;

return [

    /*
    | Pages that render a visible FAQ. On these pages one normalised
    | {question, answer} list feeds both that section and faqPageSchema().
    |
    | Blog slugs are derived from EducationalContentPublisher::catalog()
    | (kind blog) via blogSlugs(). Those faq() pairs are QA-passed, so
    | the list is not copied by hand.
    | Encyclopedia is bpc-157 plus tb-500, ipamorelin, cjc-1295,
    | aod-9604 and kisspeptin. Those five slugs were added with FAQ
    | audit batch 1 (migration 2026_10_22_155000) after QA PASS.
    | Matching for encyclopedia slugs is case-insensitive.
    |
    | Every other page keeps its existing FAQPage JSON-LD and does not
    | gain a visible FAQ. Stored FAQ rows are not rewritten.
    */
    'faq_render_allowlist' => [
        'blog' => EducationalContentPublisher::blogSlugs(),
        'encyclopedia' => [
            'bpc-157',
            'tb-500',
            'ipamorelin',
            'cjc-1295',
            'aod-9604',
            'kisspeptin',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Vendor page (/brand/{slug})
    |--------------------------------------------------------------------------
    |
    | link_rating_sources: whether outside review sources (Trustpilot,
    | Google, Reviews.io) in the trust line and the Reputation cards link
    | to the vendor's page on that platform. Off by default: Colin's rule
    | since Aug 27 / Sep 1 2026 is no links out to review platforms, and
    | the Advantage Collective spec (Dec 7 2026) asks for them, so turning
    | it on is his call. Peptidemap's own reviews always link to the
    | review list on the page.
    */
    'vendor_page' => [
        'link_rating_sources' => (bool) env('VENDOR_PAGE_LINK_RATING_SOURCES', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Email list (Dec 8 2026)
    |--------------------------------------------------------------------------
    |
    | postal_address: printed at the bottom of the weekly email and price
    | alerts, which US (CAN-SPAM) and Canadian (CASL) rules require. The
    | one saved at /admin/subscribers wins; this is the fallback. While
    | both are empty, neither email sends.
    */
    'newsletter' => [
        'postal_address' => env('NEWSLETTER_POSTAL_ADDRESS'),
    ],

];
