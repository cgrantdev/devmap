<?php

use Illuminate\Support\Facades\Route;

use Inertia\Inertia;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\AdminAuthenticatedSessionController;
use App\Http\Controllers\Auth\VendorAuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Application;
use App\Http\Controllers\Vendor\VendorSettingsController;
use App\Http\Controllers\Vendor\PublicVendorController;
use App\Http\Controllers\Admin\VendorsController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\BlogManagementController;
use App\Http\Controllers\Admin\ResearchManagementController;
// EducationalGuideManagementController + EducationPostsController removed
use App\Http\Controllers\Admin\EncyclopediaEntriesManagementController;
use App\Http\Controllers\Admin\CategoriesController;
use App\Http\Controllers\Admin\LocationsController;
use App\Http\Controllers\Admin\ProductsController as AdminProductsController;
use App\Http\Controllers\Admin\PagesController;
use App\Http\Controllers\Admin\ScrapingConfigController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Vendor\ImportController;
use App\Http\Controllers\Vendor\DashboardController as VendorDashboardController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Frontend\ProductsController;
use App\Http\Controllers\Frontend\BrandsController;
// Note: BrandsController also serves /vendors (see route below)
use App\Http\Controllers\Frontend\BlogsController;
use App\Http\Controllers\Frontend\GuidesController;
// EducationController removed
use App\Http\Controllers\Frontend\EncyclopediaController;
use App\Http\Controllers\Frontend\CompareController;
use App\Http\Controllers\Frontend\KnowledgeCenterController;
use App\Http\Controllers\Frontend\VendorReviewsController;
use App\Http\Controllers\Frontend\HomeController;
use App\Http\Controllers\Frontend\BecomeVendorController;
use App\Http\Controllers\Frontend\JoinController;
use App\Http\Controllers\Frontend\DemoPreviewController;
use App\Http\Controllers\Frontend\DealsController;
use App\Http\Controllers\Frontend\PagesController as FrontendPagesController;

// join.peptidemap.com is a single-purpose subdomain — its root path
// serves the vendor invitation page, not the marketplace homepage.
// Must be registered BEFORE the bare "/" route or Laravel's first-match
// resolution will hand the request to HomeController.
Route::domain('join.peptidemap.com')->group(function () {
    Route::get('/', [JoinController::class, 'show'])->name('join.root');
});

// Modern 2026 homepage is now the default
// SEO — sitemap (cached in the controller) + host-aware robots.txt.
// robots.txt is a crawler document: skip the session / cookie / Inertia
// middleware so the origin response is text/plain with no XSRF-TOKEN,
// session cookie, or Vary: X-Inertia.
Route::get('/sitemap.xml', [\App\Http\Controllers\Frontend\SitemapController::class, 'index']);
Route::get('/robots.txt', [\App\Http\Controllers\Frontend\RobotsController::class, 'show'])
    ->withoutMiddleware([
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        \App\Http\Middleware\HandleInertiaRequests::class,
        \App\Http\Middleware\LogPageView::class,
    ]);

// Per-URL social cards, drawn with GD (App\Support\Og) and disk-cached.
Route::get('/og/product/{id}.png', [\App\Http\Controllers\Frontend\ProductOgImageController::class, 'show'])
    ->whereNumber('id')->name('og.product');
Route::get('/og/brand/{slug}.png', [\App\Http\Controllers\Frontend\BrandOgImageController::class, 'show'])
    ->where('slug', '[A-Za-z0-9-]+')->name('og.brand');
Route::get('/og/compound/{slug}.png', [\App\Http\Controllers\Frontend\CompoundOgImageController::class, 'show'])
    ->where('slug', '[A-Za-z0-9-]+')->name('og.compound');
Route::get('/og/coupon/{slug}.png', [\App\Http\Controllers\Frontend\CouponOgImageController::class, 'show'])
    ->where('slug', '[A-Za-z0-9-]+')->name('og.coupon');
Route::get('/og/page/{key}.png', [\App\Http\Controllers\Frontend\PageOgImageController::class, 'show'])
    ->where('key', '[a-z]+')->name('og.page');
Route::get('/og/calculator/{slug}.png', [\App\Http\Controllers\Frontend\PageOgImageController::class, 'calculator'])
    ->where('slug', '[A-Za-z0-9-]+')->name('og.calculator');

Route::get('/', [HomeController::class, 'v2'])->name('home');
// Legacy homepage (kept for reference, remove when fully migrated)
Route::get('/home-old', [HomeController::class, 'index'])->name('home.old');
// Preview route still works as an alias
Route::get('/home-v2', [HomeController::class, 'v2'])->name('home.v2');

// Affiliate outbound redirect (click tracking)
Route::get('/go/{product}', [\App\Http\Controllers\OutboundClickController::class, 'redirect'])
    ->middleware('throttle:60,1')
    ->name('product.go');

// WooCommerce auth callback (no CSRF — called by WooCommerce server).
// Public on purpose: the one-time token WooCommerce sends back as user_id
// is the only proof a post is real. See WooCommerceAuthController.
Route::post('/api/woo-auth-callback', [\App\Http\Controllers\Admin\WooCommerceAuthController::class, 'handleCallback'])
    ->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class]);

// Email signups: footer, slide-in, coming-soon page and the price-drop
// alert boxes (no CSRF — the static coming soon page posts here too).
// Double opt-in; see NewsletterController.
Route::post('/api/subscribe', [\App\Http\Controllers\Frontend\NewsletterController::class, 'subscribe'])
    ->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('newsletter.subscribe');
Route::get('/subscribe/confirm/{token}', [\App\Http\Controllers\Frontend\NewsletterController::class, 'confirm'])
    ->where('token', '[A-Za-z0-9]{20,64}')
    ->middleware('throttle:30,1')
    ->name('newsletter.confirm');
Route::get('/subscribe/unsubscribe/{token}', [\App\Http\Controllers\Frontend\NewsletterController::class, 'unsubscribePage'])
    ->where('token', '[A-Za-z0-9]{20,64}')
    ->middleware('throttle:30,1')
    ->name('newsletter.unsubscribe');
// Also the one-click target mail apps POST to (RFC 8058), so no CSRF.
Route::post('/subscribe/unsubscribe/{token}', [\App\Http\Controllers\Frontend\NewsletterController::class, 'unsubscribe'])
    ->where('token', '[A-Za-z0-9]{20,64}')
    ->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('newsletter.unsubscribe.post');

// WordPress plugin connect endpoint (no CSRF — called from external WP installs)
Route::post('/api/vendor-plugin/connect', [\App\Http\Controllers\Api\VendorPluginController::class, 'connect'])
    ->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class])
    ->name('api.vendor-plugin.connect');

// Search
Route::get('/search', [\App\Http\Controllers\Frontend\SearchController::class, 'index'])->name('search');
Route::get('/api/search/suggest', \App\Http\Controllers\Frontend\SearchSuggestController::class)->middleware('throttle:120,1')->name('search.suggest');

// Frontend pages
Route::get('/products', [ProductsController::class, 'index'])->name('products');
Route::get('/product/{vendorSlug}/{productSlug}/{id}', [ProductsController::class, 'showProduct'])
    ->whereNumber('id')
    ->name('product.detail');
Route::get('/product/{slug}/{id}', function ($slug, $id) {
    $product = \App\Models\Product::with('brand')->find($id);
    if (!$product || !$product->brand) {
        abort(404);
    }
    return redirect()->route('product.detail', [
        'vendorSlug' => $product->brand->slug,
        'productSlug' => $product->slug,
        'id' => $product->id,
    ], 301);
})->whereNumber('id')->name('product.detail.legacy');
Route::get('/product/{slug}', [ProductsController::class, 'show'])->name('product.show');
Route::get('/brand/{slug}', [ProductsController::class, 'byBrand'])->name('brand.products');

// Inline single-field edit for a vendor's own storefront. Auth + owner
// check happen inside the controller. Fires from the click-to-edit UI
// on /brand/{slug} — one POST per field on blur/save.
Route::middleware('auth')->post('/brand/{slug}/edit-field', [\App\Http\Controllers\Frontend\StorefrontEditController::class, 'update'])
    ->name('brand.edit-field');
Route::get('/brand/{slug}/products', function ($slug) {
    return redirect()->route('brand.products', ['slug' => $slug], 301);
})->name('brand.products.legacy');
Route::get('/brands', [BrandsController::class, 'index'])->name('brands');
Route::redirect('/blog', '/blogs', 301);
Route::get('/blogs', [BlogsController::class, 'index'])->name('blogs');
Route::get('/blog/{slug}', [BlogsController::class, 'show'])->name('blog.show');
Route::get('/guides', [GuidesController::class, 'index'])->name('guides.index');
Route::get('/guides/{slug}', [GuidesController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->name('guides.show');
// Education posts removed — content now lives in Encyclopedia + Blog
Route::get('/encyclopedia', [EncyclopediaController::class, 'index'])->name('encyclopedia');
// Legacy /encyclopedia/article/{slug} redirects to clean URL.
// Registered before the catch-all so "article/..." is not swallowed.
Route::get('/encyclopedia/article/{slug}', function ($slug) {
    $target = \App\Models\ProductCategory::encyclopediaRedirectPath($slug)
        ?? \App\Support\EncyclopediaSlug::path($slug)
        ?? '/encyclopedia/'.$slug;

    return redirect(\App\Support\EncyclopediaSlug::withRequestQuery($target), 301);
});
// Permissive so historical sitemap slugs that contain "/" (Selank/Semax,
// "BPC-157 / TB500 / Cartalax") reach the controller, which 301s them.
// The route does not gain a new encyclopedia page for those blends.
Route::get('/encyclopedia/{slug}', [EncyclopediaController::class, 'showArticle'])
    ->where('slug', '.+')
    ->name('encyclopedia.show');
// Dedicated /bacteriostatic-water landing page — must come BEFORE the
// /{slug} catch-all at the bottom of this file.
Route::get('/bacteriostatic-water', [\App\Http\Controllers\Frontend\BacteriostaticWaterController::class, 'show'])
    ->name('bacteriostatic-water');

Route::get('/compare', [CompareController::class, 'index'])->name('compare');
// Per-compound compare pages — /compare/bpc-157, /compare/semaglutide, etc.
// Placed AFTER /compare (specific). The pattern is permissive so historical
// sitemap slugs (BPC-157, "Vitamin B12", slash blends) reach the controller,
// which 301s them to the canonical [a-z0-9-]+ URL. A second route with the
// same URI cannot coexist — Laravel's route collection replaces it.
Route::get('/compare/{slug}', [CompareController::class, 'show'])
    ->where('slug', '.+')
    ->name('compare.compound');

// Coupon-code landing pages — Colin Sep 16, targeting the
// "{brand} coupon code" GSC cluster (glow aminos coupon = pos 9.3
// with 74 imp/mo). Narrow-intent page: brand + code + click-through.
Route::get('/coupon/{slug}', [\App\Http\Controllers\Frontend\CouponController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->name('coupon.brand');
// Shared handler for /calculator and /calculator/{slug}. Passing a slug
// prefills a specific preset and emits compound-targeted SEO so each
// compound gets its own ranking lane (semaglutide calculator, tirzepatide
// calculator, bpc-157 calculator, etc).
$calculatorRenderer = function (?string $compoundSlug = null) {
    $seoPage = \App\Models\SeoPage::where('key', 'calculator')->first();
    $preset = $compoundSlug ? \App\Support\CalculatorPresets::findBySlug($compoundSlug) : null;
    if ($compoundSlug && !$preset) {
        abort(404);
    }

    // Compound-specific SEO when a slug is provided. Otherwise the
    // generic calculator landing SEO.
    if ($preset) {
        $compound = \App\Support\CalculatorPresets::compoundName($preset);
        $defaultTitle = "{$compound} Reconstitution Calculator — Dose, BAC Water & Syringe Units";
        $defaultDescription = "Free {$compound} calculator preloaded with the {$preset['name']} preset ({$preset['mg']}mg vial, {$preset['water']}mL BAC water, {$preset['dose']}mcg aliquot). Reconstitution, dosage and schedule modes with instant insulin-syringe unit output. Shareable result. Research use only.";

        // Per-preset SEO override authored by the SEO agency
        // (/admin/seo/calculators). Prefer DB fields when present,
        // fall back to the compound-generated defaults above.
        $presetOverride = \App\Models\CalculatorPresetSeo::query()
            ->where('slug', $preset['slug'])
            ->first();
        if ($presetOverride) {
            if (trim((string) $presetOverride->title) !== '') {
                $defaultTitle = $presetOverride->title;
            }
            if (trim((string) $presetOverride->description) !== '') {
                $defaultDescription = $presetOverride->description;
            }
        }
    } else {
        // Sep 7 2026 revenue push: title targets 'best peptide calculator'
        // + 'peptide dosage calculator' commercial-intent queries. Description
        // leads with concrete numbers (presets, dose types) so the SERP snippet
        // is scan-friendly and click-driving.
        $defaultTitle = 'Best Peptide Calculator — Reconstitution, Dosage & Schedule · Free · No Signup';
        $defaultDescription = 'The most-used peptide calculator on the internet. 55+ preset compounds across GLP-1s, growth, healing, longevity and cognitive peptides, with instant syringe unit output. Reconstitution, dosage, and schedule modes. Shareable results. RUO.';
    }
    $pageUrl = $preset ? url('/calculator/' . $preset['slug']) : url('/calculator');
    // Agency page copy (/admin/seo/calculators, Nov 2026): H1, intro, body
    // and FAQs. Each part replaces its default; blank parts keep it.
    $copy = \App\Models\PageContent::forPage(
        \App\Models\PageContent::CALCULATOR,
        $preset ? $preset['slug'] : \App\Models\PageContent::CALCULATOR_INDEX
    );
    $copyFaqs = $copy ? $copy->faqPairs() : [];
    // On compound-specific pages the SeoPage override is for the generic
    // landing — do not apply it, so each compound page emits its unique
    // compound-targeted title and meta.
    $usePageOverride = !$preset;
    $seo = [
        'key' => 'calculator',
        'title' => $usePageOverride ? ($seoPage?->title ?: $defaultTitle) : $defaultTitle,
        'description' => $usePageOverride ? ($seoPage?->description ?: $defaultDescription) : $defaultDescription,
        'og_title' => $usePageOverride ? ($seoPage?->og_title ?: ($seoPage?->title ?: $defaultTitle)) : $defaultTitle,
        'og_description' => $usePageOverride ? ($seoPage?->og_description ?: ($seoPage?->description ?: $defaultDescription)) : $defaultDescription,
        // Agency image on the generic page if set, else the drawn card
        // (one per preset).
        'og_image' => ($usePageOverride && $seoPage?->og_image)
            ? $seoPage->og_image
            : ($preset ? \App\Support\OgImageUrl::calculator($preset['slug']) : \App\Support\OgImageUrl::page('calculator')),
        'url' => $pageUrl,
        'prefilled_preset_slug' => $preset['slug'] ?? null,
        // HowTo JSON-LD earns numbered-step SERP treatment for peptide
        // reconstitution — matches the step block rendered by Calculator.vue.
        // Deliberately scoped to reconstitution only (no injection guides).
        'schema' => [
            // WebApplication — signals this is an interactive tool, not
            // a landing page. Gets calculator-type rich results in some
            // contexts + boosts intent match on 'calculator' queries.
            [
                '@context' => 'https://schema.org',
                '@type' => 'WebApplication',
                '@id' => url('/calculator') . '#app',
                'name' => 'Peptide Calculator',
                'description' => 'Free peptide reconstitution + research quantity + schedule calculator with 55+ preset compounds across GLP-1, growth, healing, longevity and cognitive categories.',
                'url' => url('/calculator'),
                'applicationCategory' => 'HealthApplication',
                'operatingSystem' => 'Any',
                'browserRequirements' => 'JavaScript',
                'offers' => [
                    '@type' => 'Offer',
                    'price' => '0',
                    'priceCurrency' => 'USD',
                ],
            ],
            // HowTo — numbered-step SERP treatment for reconstitution queries.
            [
                '@context' => 'https://schema.org',
                '@type' => 'HowTo',
                '@id' => url('/calculator') . '#reconstitution-howto',
                'name' => 'How to reconstitute research peptides',
                'description' => 'Step-by-step reconstitution of lyophilized peptides with bacteriostatic water for laboratory research use.',
                'totalTime' => 'PT5M',
                'supply' => [
                    ['@type' => 'HowToSupply', 'name' => 'Lyophilized peptide vial'],
                    ['@type' => 'HowToSupply', 'name' => 'Bacteriostatic water'],
                    ['@type' => 'HowToSupply', 'name' => 'Alcohol swabs'],
                ],
                'tool' => [['@type' => 'HowToTool', 'name' => '1 mL (100-unit) insulin syringe']],
                'step' => [
                    ['@type' => 'HowToStep', 'position' => 1, 'name' => 'Gather supplies', 'text' => 'Prepare the lyophilized peptide vial, bacteriostatic water, alcohol swabs, and a 1 mL syringe.'],
                    ['@type' => 'HowToStep', 'position' => 2, 'name' => 'Calculate concentration', 'text' => 'Enter the peptide amount on the vial (e.g. 5 mg) and the volume of BAC water — a common ratio is 2 mL per 5 mg vial for 2,500 mcg/mL.'],
                    ['@type' => 'HowToStep', 'position' => 3, 'name' => 'Add water slowly', 'text' => 'Swab both vial tops with alcohol. Draw the calculated volume of BAC water and introduce it against the glass wall — do not shake or vortex.'],
                    ['@type' => 'HowToStep', 'position' => 4, 'name' => 'Measure aliquot', 'text' => 'Once the solution is clear, use the calculator to determine syringe units per aliquot — e.g. 250 mcg from a 2,500 mcg/mL solution = 10 units (0.10 mL).'],
                    ['@type' => 'HowToStep', 'position' => 5, 'name' => 'Store properly', 'text' => 'Refrigerate reconstituted peptides at 2–8 °C; typical stability is 28–30 days. Do not freeze.'],
                ],
            ],
            // FAQPage — rich Q&A snippet on common calculator queries.
            [
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                '@id' => url('/calculator') . '#faq',
                'mainEntity' => [
                    ['@type' => 'Question', 'name' => 'How do I convert a peptide research quantity into insulin syringe units?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Divide the amount per aliquot (in mcg) by the peptide concentration (in mcg/mL), then multiply by 100. Example: 250 mcg from a 2,500 mcg/mL solution = 0.10 mL = 10 units on a 100-unit insulin syringe. The calculator on this page does the math automatically.']],
                    ['@type' => 'Question', 'name' => 'How much bacteriostatic water should I use to reconstitute a 5mg peptide?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => '2 mL of bacteriostatic water per 5 mg vial is the most common ratio, giving a working concentration of 2,500 mcg/mL. Adjust the water volume to suit the aliquot size you need — more water gives finer aliquots, less water gives fewer syringe units per aliquot.']],
                    ['@type' => 'Question', 'name' => 'How long do reconstituted peptides last?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Once reconstituted with bacteriostatic water, peptides are typically stable for 28-30 days when refrigerated at 2-8 °C. Do not freeze reconstituted peptides — freezing damages the peptide structure and reduces potency.']],
                    ['@type' => 'Question', 'name' => 'Is the Peptidemap Peptide Calculator free?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Yes — completely free, no signup, no email required, no paywall. Supports 55+ preset compounds and works in reconstitution, research quantity, and schedule modes. Shareable results via URL parameters.']],
                    ['@type' => 'Question', 'name' => 'Can I share my calculator settings?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Yes — every change to the calculator updates the URL with your current settings. Copy the URL (or click the "Copy shareable link" button), and the person opening it sees the exact same inputs and results.']],
                    ['@type' => 'Question', 'name' => "What's the difference between bacteriostatic water and sterile water?", 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Bacteriostatic water contains 0.9% benzyl alcohol, which inhibits bacterial growth and lets a reconstituted peptide stay stable for 28–30 days refrigerated. Sterile water contains no preservative, so a reconstituted vial should be used within a few hours. For multi-use research vials, bacteriostatic water is standard.']],
                    ['@type' => 'Question', 'name' => 'What size insulin syringe should I use — 30, 50, or 100 units?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Choose based on the aliquot volume you need. A 30-unit (0.3 mL) syringe gives the finest resolution for small aliquots under 20 units. A 50-unit (0.5 mL) syringe is the common middle ground. A 100-unit (1 mL) syringe is best when you need to draw volumes above 0.5 mL in one pull. The calculator shows the required units for whichever syringe you pick.']],
                    ['@type' => 'Question', 'name' => 'How do I convert between mcg, mg, and IU?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => '1 mg = 1,000 mcg. So a 5mg vial = 5,000 mcg of peptide. IU (international units) are compound-specific — for example, 1 IU of HGH ≈ 0.33 mg, but every peptide has its own IU-to-mg ratio set by its monograph. For reconstitution math, always work in mg and mcg; convert IU at the end if the vendor labels in IU.']],
                    ['@type' => 'Question', 'name' => 'Can I split one vial into multiple aliquots over several days?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => "Yes — reconstituted peptide stays stable 28–30 days refrigerated at 2–8°C, so one vial typically covers a multi-week study period. The calculator's Schedule mode shows exactly how many aliquots per vial and how long one vial lasts at the chosen frequency."]],
                    ['@type' => 'Question', 'name' => 'Can I freeze reconstituted peptides to make them last longer?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => "No. Freezing a reconstituted peptide forms ice crystals that disrupt the peptide's structure and reduce its potency. The standard practice is to keep lyophilized (unmixed) powder frozen at −20°C for long-term storage, and only reconstitute what you need over the following 28–30 days — kept in the refrigerator (not the freezer) once mixed."]],
                    ['@type' => 'Question', 'name' => 'How do I know if my peptide has gone bad?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'A healthy reconstituted solution is clear and colorless. Warning signs: cloudiness, visible particulates, discoloration (yellow or brown tint), odor, or a precipitate at the bottom of the vial. Any of these indicate degradation and the vial should be discarded. Note that some peptides (notably NAD+ and GHK-Cu) are naturally coloured — know the baseline for your specific compound.']],
                    ['@type' => 'Question', 'name' => 'Can I mix two peptides into the same vial?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Some combinations are commercially sold pre-blended (CJC-1295 + Ipamorelin, BPC-157 + TB-500) and are stable together in solution. For arbitrary combinations we recommend keeping them in separate vials — some peptides interact chemically, and co-reconstitution can shorten the stable shelf life of both.']],
                ],
            ],
        ],
    ];
    if ($copyFaqs) {
        // The page shows the agency FAQs instead of the default 12, so the
        // FAQPage node is rebuilt from the same list.
        $seo['schema'] = array_values(array_filter(array_map(
            fn ($node) => ($node['@type'] ?? null) === 'FAQPage'
                ? \App\Support\FaqPage::schema($copyFaqs, $pageUrl . '#faq')
                : $node,
            $seo['schema']
        )));
    }
    if ($copy?->body_html) {
        // Agency copy replaces the reconstitution guide the HowTo mirrors.
        $seo['schema'] = array_values(array_filter(
            $seo['schema'],
            fn ($node) => ($node['@type'] ?? null) !== 'HowTo'
        ));
    }

    // Compound pages get a compound H1 (visible and SSR); the generic
    // landing keeps its title-derived H1. Titles and metas are untouched.
    // An agency H1 replaces either.
    $heading = $preset ? \App\Support\CalculatorPresets::compoundName($preset) . ' Calculator' : null;
    if ($copy?->h1) {
        $heading = $copy->h1;
    }
    if ($heading) {
        $seo['h1'] = $heading;
    }
    session(['page_seo_data' => $seo]);

    return Inertia::render('Frontend/Calculator', [
        'seo' => $seo,
        'presets' => \App\Support\CalculatorPresets::all(),
        'heading' => $heading,
        'pricing' => $preset ? \App\Support\CalculatorPresets::pricing($preset) : null,
        'copy' => $copy ? [
            'intro_html' => $copy->intro_html,
            'body_html' => $copy->body_html,
            'faqs' => $copyFaqs,
        ] : null,
    ]);
};

Route::get('/calculator', fn () => $calculatorRenderer(null))->name('calculator');
Route::get('/calculator/{compound}', fn (string $compound) => $calculatorRenderer($compound))
    ->where('compound', '[a-z0-9-]+')
    ->name('calculator.compound');
Route::get('/news', [KnowledgeCenterController::class, 'index'])->name('news');
Route::get('/research/{id}', [KnowledgeCenterController::class, 'showResearch'])->name('research.show');
Route::get('/deals', [DealsController::class, 'index'])->name('deals');
Route::get('/become-a-vendor', [BecomeVendorController::class, 'index'])->name('become-a-vendor');
Route::post('/become-a-vendor', [BecomeVendorController::class, 'store'])->name('become-a-vendor.store');
// Step 4 of the signup: can we read this store's products? (Dec 2026)
Route::post('/become-a-vendor/check-store', [BecomeVendorController::class, 'checkStore'])
    ->middleware('throttle:6,1')
    ->name('become-a-vendor.check-store');
Route::get('/registration-complete', [BecomeVendorController::class, 'complete'])->name('registration.complete');

// /join works on any host — used for testing on dev.peptidemap.com.
// The join.peptidemap.com root route is registered earlier in this file.
Route::get('/join', [JoinController::class, 'show'])->name('join');

// Demo preview — public entry-point that auto-logs visitors into the
// seeded Helix Research Co. demo vendor account. Restricted to the
// demo.peptidemap.com host inside the controller.
Route::post('/demo/preview-vendor', [DemoPreviewController::class, 'start'])->name('demo.preview-vendor');
Route::post('/demo/exit', [DemoPreviewController::class, 'exit'])->name('demo.exit');

// Vendor Reviews
Route::post('/brands/{brandId}/reviews', [VendorReviewsController::class, 'store'])
    ->middleware(['auth', 'email.verified', 'throttle:5,60'])
    ->name('vendor.reviews.store');
Route::get('/brands/{brandId}/reviews', [VendorReviewsController::class, 'index'])->name('vendor.reviews.index');

// Customer account — manage own reviews
Route::middleware(['auth', 'email.verified'])->prefix('account')->group(function () {
    Route::get('/reviews', [\App\Http\Controllers\Frontend\AccountReviewsController::class, 'index'])->name('account.reviews');
    Route::put('/reviews/{id}', [\App\Http\Controllers\Frontend\AccountReviewsController::class, 'update'])->name('account.reviews.update');
    Route::delete('/reviews/{id}', [\App\Http\Controllers\Frontend\AccountReviewsController::class, 'destroy'])->name('account.reviews.destroy');
    Route::get('/wishlist', [\App\Http\Controllers\Frontend\WishlistController::class, 'index'])->name('account.wishlist');
    Route::delete('/wishlist/{id}', [\App\Http\Controllers\Frontend\WishlistController::class, 'destroy'])->name('account.wishlist.destroy');
});

// Wishlist toggle — auth-required + rate-limited to prevent spam. Registered
// well before the catch-all /{slug} route below so it isn't shadowed.
Route::post('/wishlist/toggle', [\App\Http\Controllers\Frontend\WishlistController::class, 'toggle'])
    ->middleware(['auth', 'throttle:60,1'])
    ->name('wishlist.toggle');

// Guest routes
Route::middleware('guest')->group(function () {
    // Vendor routes
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    // All login pages redirect to unified /login
    Route::get('/vendor/login', fn () => redirect('/login'))->name('vendor.login');
    Route::get('/admin/login', fn () => redirect('/login'))->name('admin.login');
});

// Email verification routes (require authentication but not email verification)
Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'show'])->name('verification.notice');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->name('verification.send');
});

// Email verification link (no auth required as it's clicked from email)
// This route handles both signed URLs and route parameters
Route::get('/email/verify/{id?}/{hash?}', [EmailVerificationController::class, 'verify'])->name('verification.verify');

// Vendor routes
Route::middleware(['auth', 'role:vendor', 'email.verified'])->prefix('vendor')->group(function () {
    Route::get('/dashboard', [VendorDashboardController::class, 'index'])->name('vendor.dashboard');
    // Certification claims (cGMP, independent testing) — vendor submits
    // documentation, Julia verifies in admin queue. See docs/vendor-certifications.md.
    Route::get('/certifications', [\App\Http\Controllers\Vendor\CertificationsController::class, 'index'])->name('vendor.certifications');
    Route::post('/certifications', [\App\Http\Controllers\Vendor\CertificationsController::class, 'store'])->name('vendor.certifications.store');
    // Sales, COAs, city/region and business details for the vendor's
    // pages. Each waits for Julia in /admin/vendor-submissions (Colin,
    // Dec 4 2026). Each has its own page in the vendor menu (Colin, Dec 9
    // 2026); the forms still post to the /coupon-page/* routes below.
    Route::get('/coupon-page', [\App\Http\Controllers\Vendor\CouponPageController::class, 'show'])->name('vendor.coupon-page');
    Route::get('/coas', [\App\Http\Controllers\Vendor\CouponPageController::class, 'coasPage'])->name('vendor.coas');
    Route::get('/location', [\App\Http\Controllers\Vendor\CouponPageController::class, 'locationPage'])->name('vendor.location');
    Route::get('/business-details', [\App\Http\Controllers\Vendor\CouponPageController::class, 'detailsPage'])->name('vendor.business-details');
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/coupon-page/sales', [\App\Http\Controllers\Vendor\CouponPageController::class, 'storeSale'])->name('vendor.coupon-page.sales.store');
        Route::delete('/coupon-page/sales/{id}', [\App\Http\Controllers\Vendor\CouponPageController::class, 'destroySale'])->whereNumber('id')->name('vendor.coupon-page.sales.destroy');
        Route::post('/coupon-page/coas', [\App\Http\Controllers\Vendor\CouponPageController::class, 'storeCoa'])->name('vendor.coupon-page.coas.store');
        Route::delete('/coupon-page/coas/{id}', [\App\Http\Controllers\Vendor\CouponPageController::class, 'destroyCoa'])->whereNumber('id')->name('vendor.coupon-page.coas.destroy');
        Route::post('/coupon-page/location', [\App\Http\Controllers\Vendor\CouponPageController::class, 'submitLocation'])->name('vendor.coupon-page.location');
        // Legal company name and returns line for the vendor page.
        Route::post('/coupon-page/details', [\App\Http\Controllers\Vendor\CouponPageController::class, 'submitDetails'])->name('vendor.coupon-page.details');
    });
    Route::get('/storefront-analytics', [VendorDashboardController::class, 'storefrontAnalytics'])->name('vendor.storefront-analytics');
    Route::get('/advertisement-analytics', [VendorDashboardController::class, 'advertisementAnalytics'])->name('vendor.advertisement-analytics');
    Route::get('/reviews', [VendorDashboardController::class, 'reviews'])->name('vendor.reviews');
    Route::post('/reviews/{id}/reply', [VendorDashboardController::class, 'reply'])->name('vendor.reviews.reply');
    Route::post('/reviews/{id}/flag', [VendorDashboardController::class, 'flag'])->name('vendor.reviews.flag');
    Route::post('/reviews/{id}/unflag', [VendorDashboardController::class, 'unflag'])->name('vendor.reviews.unflag');
    Route::get('/import', [ImportController::class, 'index'])->name('vendor.import');
    Route::get('/import/template.xml', [ImportController::class, 'template'])->name('vendor.import.template');
    Route::post('/import/file', [ImportController::class, 'importFromFile'])->name('vendor.import.file');
    Route::post('/import/url', [ImportController::class, 'importFromUrl'])->name('vendor.import.url');
    Route::get('/products', [VendorDashboardController::class, 'products'])->name('vendor.products');
    Route::get('/products/{product}/edit', [VendorDashboardController::class, 'editProduct'])->name('vendor.products.edit');
    Route::put('/products/{product}', [VendorDashboardController::class, 'updateProduct'])->name('vendor.products.update');
    Route::patch('/products/{product}/hidden', [VendorDashboardController::class, 'setProductHidden'])->name('vendor.products.hidden');
    Route::post('/products/bulk-hidden', [VendorDashboardController::class, 'bulkSetProductHidden'])->name('vendor.products.bulk-hidden');
    Route::delete('/products/{product}', [ImportController::class, 'deleteProduct'])->name('vendor.products.delete');
    Route::get('/profile', [VendorDashboardController::class, 'profile'])->name('vendor.profile');
    Route::post('/profile', [VendorDashboardController::class, 'updateProfile'])->name('vendor.profile.update');
    Route::get('/settings', [VendorSettingsController::class, 'show'])->name('vendor.settings');
    Route::post('/settings', [VendorSettingsController::class, 'update'])->name('vendor.settings.update');

    // WooCommerce + other vendor integrations
    Route::get('/integrations', [\App\Http\Controllers\Vendor\IntegrationsController::class, 'show'])->name('vendor.integrations');
    Route::post('/integrations/woo', [\App\Http\Controllers\Vendor\IntegrationsController::class, 'store'])->name('vendor.integrations.woo.store');
    Route::post('/integrations/woo/sync', [\App\Http\Controllers\Vendor\IntegrationsController::class, 'sync'])->name('vendor.integrations.woo.sync');
    Route::delete('/integrations/woo', [\App\Http\Controllers\Vendor\IntegrationsController::class, 'destroy'])->name('vendor.integrations.woo.destroy');
    Route::post('/integrations/catalog-check', [\App\Http\Controllers\Vendor\IntegrationsController::class, 'check'])->name('vendor.integrations.catalog-check');
    Route::post('/integrations/catalog-connect', [\App\Http\Controllers\Vendor\IntegrationsController::class, 'connect'])->name('vendor.integrations.catalog-connect');
});

// Dev-console runner with bearer-token auth — Claude's out-of-session
// trigger point. The route lives OUTSIDE the admin middleware group
// because it carries its own auth via the DEV_CONSOLE_TOKEN env var
// (checked in controller). Set that env var in Forge to a long random
// string; leave unset to disable the token path entirely (session-authed
// /admin/dev/console/run keeps working regardless).
Route::post('/api/dev-console/run', [\App\Http\Controllers\Admin\DevConsoleController::class, 'runWithToken'])
    ->name('api.dev-console.run');

// Admin routes
// Added seo_agency role (Colin 10/23) so the agency can access
// SEO-relevant admin pages. BlockSeoAgency middleware strips them
// from sensitive sections (vendors, users, settings, dev console).
Route::middleware(['auth', 'role:admin,admin_viewer,seo_agency', 'email.verified', 'block.viewer.writes', \App\Http\Middleware\BlockSeoAgency::class])->prefix('admin')->group(function () {
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('admin.dashboard');

    // In-admin profile editor — change name/email/password without
    // leaving the admin UI. Available to every admin role including
    // seo_agency so Jake can rotate the generated password.
    Route::get('/profile', [\App\Http\Controllers\Admin\ProfileController::class, 'edit'])->name('admin.profile');
    Route::post('/profile', [\App\Http\Controllers\Admin\ProfileController::class, 'updateProfile'])->name('admin.profile.update');
    Route::post('/profile/password', [\App\Http\Controllers\Admin\ProfileController::class, 'updatePassword'])->name('admin.profile.password');

    // CEO-only dashboard. ceo.only middleware locks the endpoint down to
    // info@peptidemap.com; sidebar link is gated separately in Vue via
    // the `is_ceo` shared prop.
    Route::middleware('ceo.only')->prefix('ceo')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\CeoDashboardController::class, 'index'])->name('admin.ceo');
        Route::post('/agent-runs', [\App\Http\Controllers\Admin\CeoDashboardController::class, 'storeAgentRun'])->name('admin.ceo.agent-run.store');
        Route::post('/recommendations', [\App\Http\Controllers\Admin\CeoDashboardController::class, 'storeRecommendation'])->name('admin.ceo.rec.store');
        Route::patch('/recommendations/{recommendation}', [\App\Http\Controllers\Admin\CeoDashboardController::class, 'updateRecommendation'])->name('admin.ceo.rec.update');
        Route::delete('/recommendations/{recommendation}', [\App\Http\Controllers\Admin\CeoDashboardController::class, 'destroyRecommendation'])->name('admin.ceo.rec.destroy');
        Route::post('/notepad', [\App\Http\Controllers\Admin\CeoDashboardController::class, 'saveNotepad'])->name('admin.ceo.notepad.save');
    });

    // GSC OAuth — kept OUTSIDE the /ceo prefix so the redirect URI
    // registered in Google Cloud (/admin/gsc/callback) matches what
    // Laravel actually routes. Same ceo.only gate applies.
    Route::middleware('ceo.only')->group(function () {
        Route::get('/gsc/connect', [\App\Http\Controllers\Admin\GscOAuthController::class, 'connect'])->name('admin.gsc.connect');
        Route::get('/gsc/callback', [\App\Http\Controllers\Admin\GscOAuthController::class, 'callback'])->name('admin.gsc.callback');
        Route::post('/gsc/disconnect', [\App\Http\Controllers\Admin\GscOAuthController::class, 'disconnect'])->name('admin.gsc.disconnect');
    });

    // Internal SEO inventory + notes scratchpad. Same ceo.only gate as
    // /admin/ceo. Excluded from sitemap; noindex header on the response;
    // /admin/* already disallowed in robots.txt.
    // SEO dashboard — agency-facing. NOT ceo.only so the agency can log
    // in and work directly. Overview + Playbook sections live here; the
    // internal /admin/seo-wip stays CEO-only for the ops inventory.
    Route::get('/seo', [\App\Http\Controllers\Admin\SeoDashboardController::class, 'index'])->name('admin.seo');
    Route::get('/seo/pages', [\App\Http\Controllers\Admin\SeoDashboardController::class, 'pages'])->name('admin.seo.pages');
    Route::post('/seo/pages', [\App\Http\Controllers\Admin\SeoDashboardController::class, 'savePage'])->name('admin.seo.pages.save');
    Route::delete('/seo/pages/{seoPage}', [\App\Http\Controllers\Admin\SeoDashboardController::class, 'deletePage'])->name('admin.seo.pages.delete');
    Route::get('/seo/playbook', [\App\Http\Controllers\Admin\SeoDashboardController::class, 'playbook'])->name('admin.seo.playbook');

    // Redirect manager — SEO agency tool for 301/302 forwards without
    // code access. Advantage Collective Oct 2026 audit, Part 5.
    Route::get('/redirects', [\App\Http\Controllers\Admin\RedirectsController::class, 'index'])->name('admin.redirects');
    Route::post('/redirects', [\App\Http\Controllers\Admin\RedirectsController::class, 'store'])->name('admin.redirects.store');
    Route::put('/redirects/{redirect}', [\App\Http\Controllers\Admin\RedirectsController::class, 'update'])->name('admin.redirects.update');
    Route::delete('/redirects/{redirect}', [\App\Http\Controllers\Admin\RedirectsController::class, 'destroy'])->name('admin.redirects.destroy');

    // Content issue scanner — finds internal notes bleeding onto public
    // pages. Audit Part 5, ~12 known hits.
    Route::get('/content-scanner', [\App\Http\Controllers\Admin\ContentScannerController::class, 'index'])->name('admin.content-scanner');

    // SEO changelog — every SEO-relevant change in one place, visible to
    // both Colin and the agency. Not git-log driven — curated entries.
    Route::get('/seo/changelog', [\App\Http\Controllers\Admin\SeoChangelogController::class, 'index'])->name('admin.seo.changelog');
    Route::post('/seo/changelog', [\App\Http\Controllers\Admin\SeoChangelogController::class, 'store'])->name('admin.seo.changelog.store');
    Route::delete('/seo/changelog/{seoChange}', [\App\Http\Controllers\Admin\SeoChangelogController::class, 'destroy'])->name('admin.seo.changelog.destroy');

    // Brand SEO editor — narrow slice of /admin/vendors exposing ONLY
    // the brand-page SEO fields (title, meta, OG) + long-form description.
    // Lets the SEO agency fix brand-page SEO without reaching financial
    // / scraping / affiliate data. Audit Part 3 brand-title fixes.
    Route::get('/seo/brands', [\App\Http\Controllers\Admin\SeoBrandsController::class, 'index'])->name('admin.seo.brands');
    Route::get('/seo/brands/{brand}/edit', [\App\Http\Controllers\Admin\SeoBrandsController::class, 'edit'])->name('admin.seo.brands.edit');
    Route::put('/seo/brands/{brand}', [\App\Http\Controllers\Admin\SeoBrandsController::class, 'update'])->name('admin.seo.brands.update');

    // Product SEO editor — narrow slice of /admin/products exposing ONLY
    // the SEO fields (title, meta, OG) + description. Lets the SEO
    // agency fix product-page SEO without seeing price, stock, affiliate
    // URL, scraper config, or admin lock flags.
    Route::get('/seo/products', [\App\Http\Controllers\Admin\SeoProductsController::class, 'index'])->name('admin.seo.products');
    Route::get('/seo/products/{product}/edit', [\App\Http\Controllers\Admin\SeoProductsController::class, 'edit'])->name('admin.seo.products.edit');
    Route::put('/seo/products/{product}', [\App\Http\Controllers\Admin\SeoProductsController::class, 'update'])->name('admin.seo.products.update');

    // Compound content editor shared by /product/{slug} + /compare/{slug}.
    Route::get('/seo/categories', [\App\Http\Controllers\Admin\SeoCategoriesController::class, 'index'])->name('admin.seo.categories');
    Route::get('/seo/categories/{category}/edit', [\App\Http\Controllers\Admin\SeoCategoriesController::class, 'edit'])->name('admin.seo.categories.edit');
    Route::put('/seo/categories/{category}', [\App\Http\Controllers\Admin\SeoCategoriesController::class, 'update'])->name('admin.seo.categories.update');

    // Per-preset SEO for /calculator/{slug} pages.
    Route::get('/seo/calculators', [\App\Http\Controllers\Admin\SeoCalculatorsController::class, 'index'])->name('admin.seo.calculators');
    Route::post('/seo/calculators/save', [\App\Http\Controllers\Admin\SeoCalculatorsController::class, 'save'])->name('admin.seo.calculators.save');
    Route::post('/seo/calculators/import', [\App\Http\Controllers\Admin\SeoCalculatorsController::class, 'import'])->name('admin.seo.calculators.import');
    // Page copy (H1, intro, body, FAQs) per calculator page; slug "index"
    // is /calculator itself (Jake, Nov 17 2026).
    Route::get('/seo/calculators/{slug}/content', [\App\Http\Controllers\Admin\SeoCalculatorsController::class, 'content'])
        ->where('slug', '[a-z0-9-]+')->name('admin.seo.calculators.content');
    Route::put('/seo/calculators/{slug}/content', [\App\Http\Controllers\Admin\SeoCalculatorsController::class, 'saveContent'])
        ->where('slug', '[a-z0-9-]+')->name('admin.seo.calculators.content.save');
    // Coupon page SEO: title, meta, H1, intro, body, FAQs per /coupon/{slug}.
    Route::get('/seo/coupons', [\App\Http\Controllers\Admin\SeoCouponsController::class, 'index'])->name('admin.seo.coupons');
    Route::get('/seo/coupons/{brand}/edit', [\App\Http\Controllers\Admin\SeoCouponsController::class, 'edit'])->name('admin.seo.coupons.edit');
    Route::put('/seo/coupons/{brand}', [\App\Http\Controllers\Admin\SeoCouponsController::class, 'update'])->name('admin.seo.coupons.update');
    // "Code last verified" date for the coupon page (agency spec, Dec 2026).
    Route::put('/seo/coupons/{brand}/code-check', [\App\Http\Controllers\Admin\SeoCouponsController::class, 'codeCheck'])->name('admin.seo.coupons.code-check');

    // Per-page analytics — GSC + internal signals for any one URL.
    // Deep-linked from the frontend AdminBar's "Analytics" button.
    Route::get('/analytics/page', [\App\Http\Controllers\Admin\PageAnalyticsController::class, 'show'])->name('admin.analytics.page');

    Route::middleware('ceo.only')->group(function () {
        Route::get('/seo-wip', [\App\Http\Controllers\Admin\SeoWipController::class, 'index'])->name('admin.seo-wip');
        Route::post('/seo-wip/notes', [\App\Http\Controllers\Admin\SeoWipController::class, 'saveNotes'])->name('admin.seo-wip.notes');

        // Dev console — whitelisted artisan runner so Colin / Claude
        // can trigger scrapers + maintenance from the browser instead
        // of Forge SSH. CEO-only; whitelist in the controller is the
        // entire interface. See DevConsoleController.
        Route::get('/dev/console', [\App\Http\Controllers\Admin\DevConsoleController::class, 'index'])->name('admin.dev.console');
        Route::post('/dev/console/run', [\App\Http\Controllers\Admin\DevConsoleController::class, 'run'])->name('admin.dev.console.run');
    });
    Route::get('/vendors', [VendorsController::class, 'index'])->name('admin.vendors');
    Route::get('/applicants', [VendorsController::class, 'applicants'])->name('admin.applicants');
    Route::get('/vendors/create', [VendorsController::class, 'create'])->name('admin.vendors.create');
    Route::post('/vendors', [VendorsController::class, 'store'])->name('admin.vendors.store');
    Route::get('/vendors/{id}/edit', [VendorsController::class, 'edit'])->name('admin.vendors.edit');
    Route::post('/vendors/{id}', [VendorsController::class, 'update'])->name('admin.vendors.update');
    Route::delete('/vendors/{id}', [VendorsController::class, 'destroy'])->name('admin.vendors.destroy');
    // Coupon boost — Julia launches limited-time promos without needing to
    // remember to revert the % afterward. VendorSetting handles the state
    // transitions; auto-revert runs via RevertExpiredCouponBoosts.
    Route::post('/vendors/{id}/coupon-boost', [VendorsController::class, 'applyCouponBoost'])
        ->name('admin.vendors.coupon-boost.apply');
    Route::delete('/vendors/{id}/coupon-boost', [VendorsController::class, 'cancelCouponBoost'])
        ->name('admin.vendors.coupon-boost.cancel');

    // Admin-force trust badges (Colin PMAP Sep 16) — bypasses vendor
    // upload flow when Julia has proof out-of-band.
    Route::post('/vendors/{id}/certification-badge', [VendorsController::class, 'setCertificationBadge'])
        ->name('admin.vendors.certification-badge');

    // Stackable marketing promos — Colin PMAP #3. Julia adds/edits/removes
    // per-vendor promos from the vendor edit page. Distinct from the
    // coupon-boost above: those are temporary bumps of the vendor's
    // baseline discount %. These are separate marketing offers.
    Route::post('/vendors/{brand}/promotions', [\App\Http\Controllers\Admin\VendorPromotionsController::class, 'store'])
        ->name('admin.vendors.promotions.store');
    Route::post('/vendors/{brand}/promotions/{id}', [\App\Http\Controllers\Admin\VendorPromotionsController::class, 'update'])
        ->name('admin.vendors.promotions.update');
    Route::delete('/vendors/{brand}/promotions/{id}', [\App\Http\Controllers\Admin\VendorPromotionsController::class, 'destroy'])
        ->name('admin.vendors.promotions.destroy');

    // COA screenshots for the vendor's coupon page (Dec 2026 mockup).
    Route::post('/vendors/{brand}/coas', [\App\Http\Controllers\Admin\VendorCoasController::class, 'store'])
        ->name('admin.vendors.coas.store');
    Route::delete('/vendors/{brand}/coas/{id}', [\App\Http\Controllers\Admin\VendorCoasController::class, 'destroy'])
        ->name('admin.vendors.coas.destroy');

    // "Prices checked" by hand for the vendor's coupon page (agency spec,
    // Dec 3 2026). See App\Support\PriceCheck.
    Route::post('/vendors/{brand}/prices-checked', [\App\Http\Controllers\Admin\VendorPriceCheckController::class, 'store'])
        ->whereNumber('brand')->name('admin.vendors.prices-checked.store');
    Route::delete('/vendors/{brand}/prices-checked', [\App\Http\Controllers\Admin\VendorPriceCheckController::class, 'destroy'])
        ->whereNumber('brand')->name('admin.vendors.prices-checked.destroy');

    // Certification claims (cGMP, independent testing). Julia reviews
    // submitted docs + approves/rejects. See docs/vendor-certifications.md.
    Route::get('/certifications', [\App\Http\Controllers\Admin\CertificationsController::class, 'index'])
        ->name('admin.certifications');
    Route::get('/certifications/{id}/document', [\App\Http\Controllers\Admin\CertificationsController::class, 'download'])
        ->name('admin.certifications.document');
    Route::post('/certifications/{id}/approve', [\App\Http\Controllers\Admin\CertificationsController::class, 'approve'])
        ->name('admin.certifications.approve');
    Route::post('/certifications/{id}/reject', [\App\Http\Controllers\Admin\CertificationsController::class, 'reject'])
        ->name('admin.certifications.reject');
    // What vendors submit from /vendor/coupon-page: sales, COAs, city and
    // region. Julia approves or rejects; only approved items show.
    Route::get('/vendor-submissions', [\App\Http\Controllers\Admin\VendorSubmissionsController::class, 'index'])
        ->name('admin.vendor-submissions');
    Route::post('/vendor-submissions/{kind}/{id}/approve', [\App\Http\Controllers\Admin\VendorSubmissionsController::class, 'approve'])
        ->whereIn('kind', ['sale', 'coa', 'location'])->whereNumber('id')->name('admin.vendor-submissions.approve');
    Route::post('/vendor-submissions/{kind}/{id}/reject', [\App\Http\Controllers\Admin\VendorSubmissionsController::class, 'reject'])
        ->whereIn('kind', ['sale', 'coa', 'location'])->whereNumber('id')->name('admin.vendor-submissions.reject');

    // Email list: signups, CSV export, weekly email preview and test,
    // mailing address, and confirmation emails for pre-Dec 8 signups.
    Route::get('/subscribers', [\App\Http\Controllers\Admin\SubscribersController::class, 'index'])
        ->name('admin.subscribers');
    Route::get('/subscribers/export', [\App\Http\Controllers\Admin\SubscribersController::class, 'export'])
        ->name('admin.subscribers.export');
    Route::get('/subscribers/preview', [\App\Http\Controllers\Admin\SubscribersController::class, 'preview'])
        ->name('admin.subscribers.preview');
    Route::post('/subscribers/test', [\App\Http\Controllers\Admin\SubscribersController::class, 'sendTest'])
        ->name('admin.subscribers.test');
    Route::post('/subscribers/address', [\App\Http\Controllers\Admin\SubscribersController::class, 'saveAddress'])
        ->name('admin.subscribers.address');
    Route::post('/subscribers/confirm-legacy', [\App\Http\Controllers\Admin\SubscribersController::class, 'confirmLegacy'])
        ->name('admin.subscribers.confirm-legacy');
    Route::delete('/subscribers/{subscriber}', [\App\Http\Controllers\Admin\SubscribersController::class, 'destroy'])
        ->whereNumber('subscriber')
        ->name('admin.subscribers.destroy');

    // Affiliates: orders, traffic, commissions and payouts from every
    // affiliate program, in one place. affiliates.owner locks all of it
    // to one login (config affiliates.owner_email). See docs/affiliate-management.md.
    Route::middleware('affiliates.owner')->prefix('affiliates')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\AffiliatesController::class, 'index'])
            ->name('admin.affiliates');
        Route::post('/sync', [\App\Http\Controllers\Admin\AffiliatesController::class, 'syncAll'])
            ->name('admin.affiliates.sync');
        Route::post('/key', [\App\Http\Controllers\Admin\AffiliatesController::class, 'saveKey'])
            ->name('admin.affiliates.key');
        Route::delete('/key', [\App\Http\Controllers\Admin\AffiliatesController::class, 'removeKey'])
            ->name('admin.affiliates.key.remove');
        Route::post('/stores/{store}/sync', [\App\Http\Controllers\Admin\AffiliatesController::class, 'syncStore'])
            ->whereNumber('store')
            ->name('admin.affiliates.stores.sync');
        Route::post('/stores/{store}/link', [\App\Http\Controllers\Admin\AffiliatesController::class, 'linkStore'])
            ->whereNumber('store')
            ->name('admin.affiliates.stores.link');
        Route::post('/vendors/{brandId}/config', [\App\Http\Controllers\Admin\AffiliatesController::class, 'saveConfig'])
            ->whereNumber('brandId')
            ->name('admin.affiliates.config');
    });
    Route::post('/vendors/{id}/toggle-status', [VendorsController::class, 'toggleStatus'])->name('admin.vendors.toggle-status');
    Route::post('/vendors/{id}/toggle-demo', [VendorsController::class, 'toggleDemo'])->name('admin.vendors.toggle-demo');
    Route::post('/vendors/{id}/approve', [VendorsController::class, 'approve'])->name('admin.vendors.approve');
    Route::post('/vendors/{id}/reject', [VendorsController::class, 'reject'])->name('admin.vendors.reject');
    // The email a vendor signs in with (Dec 2026); see updateLoginEmail().
    Route::post('/vendors/{id}/login-email', [VendorsController::class, 'updateLoginEmail'])->name('admin.vendors.login-email');
    // Vendor Discovery
    Route::get('/discover', [\App\Http\Controllers\Admin\VendorDiscoveryController::class, 'index'])->name('admin.discover');
    Route::post('/discover/scan', [\App\Http\Controllers\Admin\VendorDiscoveryController::class, 'scan'])->name('admin.discover.scan');
    Route::post('/discover/import', [\App\Http\Controllers\Admin\VendorDiscoveryController::class, 'import'])->name('admin.discover.import');
    Route::post('/discover/activate', [\App\Http\Controllers\Admin\VendorDiscoveryController::class, 'activate'])->name('admin.discover.activate');

    // Admin impersonation — log in as a vendor user to view their dashboard
    Route::get('/impersonate/{userId}', function ($userId) {
        $admin = auth()->user();
        if (!$admin || $admin->role !== 'admin') abort(403);
        $target = \App\Models\User::findOrFail($userId);
        // The affiliates login can't be borrowed this way.
        if (\App\Support\AffiliatesAccess::isOwner($target)) abort(403);
        session(['impersonating_from' => $admin->id]);
        auth()->login($target);
        return redirect('/vendor/dashboard');
    })->name('admin.impersonate');

    // Stop impersonation route moved outside admin middleware (see below)

    Route::post('/vendors/{id}/scrape', [VendorsController::class, 'triggerScrape'])->name('admin.vendors.scrape');
    Route::post('/vendors/{id}/discover-products', [VendorsController::class, 'discoverProducts'])->name('admin.vendors.discover-products');
    // "Find products automatically": check a store or product list, then
    // point the vendor's daily import at it (Dec 2026).
    Route::post('/vendors/{id}/catalog-check', [\App\Http\Controllers\Admin\VendorCatalogController::class, 'check'])->name('admin.vendors.catalog-check');
    Route::post('/vendors/{id}/catalog-connect', [\App\Http\Controllers\Admin\VendorCatalogController::class, 'connect'])->name('admin.vendors.catalog-connect');
    Route::get('/vendors/{id}/woo-connect', [\App\Http\Controllers\Admin\WooCommerceAuthController::class, 'generateAuthUrl'])->name('admin.vendors.woo-connect');
    Route::get('/vendors/{id}/products', [VendorsController::class, 'products'])->name('admin.vendors.products');
    Route::post('/vendors/{id}/products/import', [VendorsController::class, 'importProductsFromFile'])->name('admin.vendors.products.import');
    Route::post('/vendors/{id}/products/import-url', [VendorsController::class, 'importProductsFromUrl'])->name('admin.vendors.products.import-url');
    Route::post('/vendors/{id}/import-shop-url', [VendorsController::class, 'importFromShopUrl'])->name('admin.vendors.import-shop-url');
    Route::delete('/vendors/{vendorId}/products/{productId}', [VendorsController::class, 'deleteProduct'])->name('admin.vendors.products.delete');
    Route::get('/products', [VendorsController::class, 'adminProducts'])->name('admin.products');
    Route::get('/products/create', [AdminProductsController::class, 'create'])->name('admin.products.create');
    Route::post('/products', [AdminProductsController::class, 'store'])->name('admin.products.store');
    Route::get('/products/{id}/edit', [AdminProductsController::class, 'edit'])->name('admin.products.edit');
    Route::put('/products/{id}', [AdminProductsController::class, 'update'])->name('admin.products.update');
    Route::patch('/products/{id}/hidden', [AdminProductsController::class, 'setHidden'])->name('admin.products.hidden');
    Route::patch('/products/{id}/auto-update', [AdminProductsController::class, 'setAutoUpdate'])->name('admin.products.auto-update');
    // Bulk endpoints MUST be declared before the wildcard {id} routes below,
    // otherwise Laravel will match /products/bulk-delete as DELETE /products/{id="bulk-delete"}.
    Route::patch('/products/bulk-update', [AdminProductsController::class, 'bulkUpdate'])->name('admin.products.bulk-update');
    Route::delete('/products/bulk-delete', [AdminProductsController::class, 'bulkDelete'])->name('admin.products.bulk-delete');
    Route::patch('/products/{id}/quick-update', [AdminProductsController::class, 'quickUpdate'])->name('admin.products.quick-update');
    Route::delete('/products/{id}', [AdminProductsController::class, 'destroy'])->name('admin.products.destroy');
    
    // Categories
    Route::get('/categories', [CategoriesController::class, 'index'])->name('admin.categories.index');
    Route::get('/categories/create', [CategoriesController::class, 'create'])->name('admin.categories.create');
    Route::post('/categories', [CategoriesController::class, 'store'])->name('admin.categories.store');
    Route::get('/categories/{id}/edit', [CategoriesController::class, 'edit'])->name('admin.categories.edit');
    Route::get('/categories/{id}/search', [CategoriesController::class, 'search'])->name('admin.categories.search');
    Route::match(['put', 'post'], '/categories/{id}', [CategoriesController::class, 'update'])->name('admin.categories.update');
    Route::delete('/categories/{id}', [CategoriesController::class, 'destroy'])->name('admin.categories.destroy');
    Route::post('/categories/{id}/merge', [CategoriesController::class, 'merge'])->name('admin.categories.merge');
    Route::post('/categories/bulk-merge', [CategoriesController::class, 'bulkMerge'])->name('admin.categories.bulk-merge');
    Route::post('/categories/bulk-delete', [CategoriesController::class, 'bulkDelete'])->name('admin.categories.bulk-delete');
    Route::post('/categories/{id}/aliases', [CategoriesController::class, 'addAlias'])->name('admin.categories.add-alias');
    Route::delete('/categories/aliases/{aliasId}', [CategoriesController::class, 'removeAlias'])->name('admin.categories.remove-alias');
    
    // Locations
    Route::get('/locations', [LocationsController::class, 'index'])->name('admin.locations.index');
    Route::get('/locations/create', [LocationsController::class, 'create'])->name('admin.locations.create');
    Route::post('/locations', [LocationsController::class, 'store'])->name('admin.locations.store');
    Route::get('/locations/{id}/edit', [LocationsController::class, 'edit'])->name('admin.locations.edit');
    Route::put('/locations/{id}', [LocationsController::class, 'update'])->name('admin.locations.update');
    Route::delete('/locations/{id}', [LocationsController::class, 'destroy'])->name('admin.locations.destroy');
    
    // Blogs
    Route::get('/blogs', [BlogManagementController::class, 'index'])->name('admin.blogs.index');
    Route::get('/blogs/create', [BlogManagementController::class, 'create'])->name('admin.blogs.create');
    Route::post('/blogs', [BlogManagementController::class, 'store'])->name('admin.blogs.store');
    Route::get('/blogs/{id}/edit', [BlogManagementController::class, 'edit'])->name('admin.blogs.edit');
    Route::post('/blogs/{id}', [BlogManagementController::class, 'update'])->name('admin.blogs.update');
    Route::patch('/blogs/{id}/quick-update', [BlogManagementController::class, 'quickUpdate'])->name('admin.blogs.quick-update');
    Route::delete('/blogs/{id}', [BlogManagementController::class, 'destroy'])->name('admin.blogs.destroy');
    
    // Research
    Route::get('/research', [ResearchManagementController::class, 'index'])->name('admin.research.index');
    Route::get('/research/create', [ResearchManagementController::class, 'create'])->name('admin.research.create');
    Route::post('/research', [ResearchManagementController::class, 'store'])->name('admin.research.store');
    Route::get('/research/{id}/edit', [ResearchManagementController::class, 'edit'])->name('admin.research.edit');
    Route::post('/research/{id}', [ResearchManagementController::class, 'update'])->name('admin.research.update');
    Route::patch('/research/{id}/quick-update', [ResearchManagementController::class, 'quickUpdate'])->name('admin.research.quick-update');
    Route::delete('/research/{id}', [ResearchManagementController::class, 'destroy'])->name('admin.research.destroy');
    
    // Educational Guides + Education Posts removed — content in Encyclopedia + Blog
    
    // Encyclopedia Entries
    Route::get('/encyclopedia-entries', [EncyclopediaEntriesManagementController::class, 'index'])->name('admin.encyclopedia-entries.index');
    Route::get('/encyclopedia-entries/create', [EncyclopediaEntriesManagementController::class, 'create'])->name('admin.encyclopedia-entries.create');
    Route::post('/encyclopedia-entries', [EncyclopediaEntriesManagementController::class, 'store'])->name('admin.encyclopedia-entries.store');
    Route::get('/encyclopedia-entries/{id}/edit', [EncyclopediaEntriesManagementController::class, 'edit'])->name('admin.encyclopedia-entries.edit');
    Route::post('/encyclopedia-entries/{id}', [EncyclopediaEntriesManagementController::class, 'update'])->name('admin.encyclopedia-entries.update');
    Route::patch('/encyclopedia-entries/{id}/quick-update', [EncyclopediaEntriesManagementController::class, 'quickUpdate'])->name('admin.encyclopedia-entries.quick-update');
    Route::delete('/encyclopedia-entries/{id}', [EncyclopediaEntriesManagementController::class, 'destroy'])->name('admin.encyclopedia-entries.destroy');
    Route::post('/encyclopedia-entries/{id}/toggle-visibility', [EncyclopediaEntriesManagementController::class, 'toggleVisibility'])->name('admin.encyclopedia-entries.toggle-visibility');
    
    // Pages
    Route::get('/pages', [PagesController::class, 'index'])->name('admin.pages.index');
    Route::get('/pages/create', [PagesController::class, 'create'])->name('admin.pages.create');
    Route::post('/pages', [PagesController::class, 'store'])->name('admin.pages.store');
    Route::get('/pages/{id}/edit', [PagesController::class, 'edit'])->name('admin.pages.edit');
    Route::put('/pages/{id}', [PagesController::class, 'update'])->name('admin.pages.update');
    Route::delete('/pages/{id}', [PagesController::class, 'destroy'])->name('admin.pages.destroy');
    
    // Settings
    Route::get('/settings', [SettingsController::class, 'index'])->name('admin.settings');
    Route::post('/settings/general', [SettingsController::class, 'updateGeneral'])->name('admin.settings.general.update');
    Route::post('/settings/seo-pages', [SettingsController::class, 'upsertSeoPage'])->name('admin.settings.seo-pages.upsert');
    Route::delete('/settings/seo-pages/{seoPage}', [SettingsController::class, 'destroySeoPage'])->name('admin.settings.seo-pages.destroy');
    
    // Reviews
    Route::get('/reviews', [\App\Http\Controllers\Admin\ReviewsController::class, 'index'])->name('admin.reviews.index');
    Route::post('/reviews/{id}/approve', [\App\Http\Controllers\Admin\ReviewsController::class, 'approve'])->name('admin.reviews.approve');
    Route::post('/reviews/{id}/reject', [\App\Http\Controllers\Admin\ReviewsController::class, 'reject'])->name('admin.reviews.reject');
    Route::delete('/reviews/{id}', [\App\Http\Controllers\Admin\ReviewsController::class, 'destroy'])->name('admin.reviews.destroy');
    
    // Deals
    Route::get('/deals', [\App\Http\Controllers\Admin\DealsController::class, 'index'])->name('admin.deals.index');
    Route::post('/deals', [\App\Http\Controllers\Admin\DealsController::class, 'store'])->name('admin.deals.store');
    Route::put('/deals/{id}', [\App\Http\Controllers\Admin\DealsController::class, 'update'])->name('admin.deals.update');
    Route::delete('/deals/{id}', [\App\Http\Controllers\Admin\DealsController::class, 'destroy'])->name('admin.deals.destroy');
    
    // Homepage hero-slide banner management
    Route::get('/banners', [\App\Http\Controllers\Admin\BannersController::class, 'index'])->name('admin.banners.index');
    Route::post('/banners/hero-slides', [\App\Http\Controllers\Admin\BannersController::class, 'updateHeroSlides'])->name('admin.banners.hero-slides.update');
    
    // Analytics
    Route::get('/analytics', [\App\Http\Controllers\Admin\AnalyticsController::class, 'index'])->name('admin.analytics.index');
    
    // Users
    Route::get('/users', [\App\Http\Controllers\Admin\UsersController::class, 'index'])->name('admin.users.index');
    Route::get('/users/{id}/edit', [\App\Http\Controllers\Admin\UsersController::class, 'edit'])->name('admin.users.edit');
    Route::put('/users/{id}', [\App\Http\Controllers\Admin\UsersController::class, 'update'])->name('admin.users.update');
    
    // Content
    Route::get('/content', [\App\Http\Controllers\Admin\ContentController::class, 'index'])->name('admin.content.index');
    
    // Staged / scraped products review queue
    Route::get('/staged-products', [\App\Http\Controllers\Admin\StagedProductsController::class, 'index'])->name('admin.staged-products.index');
    Route::post('/staged-products/{stagedProduct}/promote', [\App\Http\Controllers\Admin\StagedProductsController::class, 'promote'])->name('admin.staged-products.promote');
    Route::post('/staged-products/{stagedProduct}/reject', [\App\Http\Controllers\Admin\StagedProductsController::class, 'reject'])->name('admin.staged-products.reject');
    Route::post('/staged-products/bulk-promote', [\App\Http\Controllers\Admin\StagedProductsController::class, 'bulkPromote'])->name('admin.staged-products.bulk-promote');
    Route::post('/staged-products/bulk-reject', [\App\Http\Controllers\Admin\StagedProductsController::class, 'bulkReject'])->name('admin.staged-products.bulk-reject');

    // Product Scraping
    Route::get('/product-scraping', [\App\Http\Controllers\Admin\ProductScrapingController::class, 'index'])->name('admin.product-scraping.index');
    Route::post('/product-scraping/{id}/toggle', [\App\Http\Controllers\Admin\ProductScrapingController::class, 'toggle'])->name('admin.product-scraping.toggle');
    Route::post('/product-scraping/{id}/scrape', [\App\Http\Controllers\Admin\ProductScrapingController::class, 'scrape'])->name('admin.product-scraping.scrape');
    Route::post('/product-scraping/{id}/edit', [\App\Http\Controllers\Admin\ProductScrapingController::class, 'edit'])->name('admin.product-scraping.edit');
    Route::post('/product-scraping/products/{id}/toggle-override', [\App\Http\Controllers\Admin\ProductScrapingController::class, 'toggleOverride'])->name('admin.product-scraping.toggle-override');
    Route::post('/product-scraping/configs', [ScrapingConfigController::class, 'store']);
    Route::put('/product-scraping/configs/{id}', [ScrapingConfigController::class, 'update'])->name('admin.product-scraping.update');
});

// Stop impersonation — outside admin middleware so vendor-role users can hit it
Route::middleware('auth')->get('/admin/stop-impersonating', function () {
    $adminId = session('impersonating_from');
    if ($adminId) {
        auth()->login(\App\Models\User::findOrFail($adminId));
        session()->forget('impersonating_from');
    }
    return redirect('/admin/vendors');
})->name('admin.stop-impersonate');

// Authentication routes
Route::post('/login', [AuthenticatedSessionController::class, 'store']);
Route::post('/register', [RegisteredUserController::class, 'store']);
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});

// Admin authentication routes
Route::post('/admin/login', [AdminAuthenticatedSessionController::class, 'store']);
Route::middleware('auth')->group(function () {
    Route::post('/admin/logout', [AdminAuthenticatedSessionController::class, 'destroy'])->name('admin.logout');
});

// Vendor authentication routes
Route::post('/vendor/login', [VendorAuthenticatedSessionController::class, 'store']);
Route::middleware('auth')->group(function () {
    Route::post('/vendor/logout', [VendorAuthenticatedSessionController::class, 'destroy'])->name('vendor.logout');
});

// /vendors now serves the modern Brands page (same controller as /brands)
// Vendor integration docs — technical guide for vendor IT teams hooking
// their catalog into Peptidemap. Must be registered BEFORE /vendors so
// Laravel doesn't try to match /vendors/integration against the index route.
Route::get('/vendors/integration', [\App\Http\Controllers\Frontend\VendorIntegrationController::class, 'show'])
    ->name('vendors.integration');

// Vendor Badge Widget. SVG is served from /badge/{slug}.svg (cached, CORS-open
// so vendor sites can embed <img>). The "grab your badge" instructions page
// lives at /for-vendors/badge/{slug?}.
Route::get('/badge/{slug}', [\App\Http\Controllers\Frontend\VendorBadgeController::class, 'svg'])
    ->where('slug', '[a-zA-Z0-9\-\.]+')
    ->name('vendor.badge.svg');
Route::get('/for-vendors/badge/{slug?}', [\App\Http\Controllers\Frontend\VendorBadgeController::class, 'show'])
    ->where('slug', '[a-zA-Z0-9\-]+')
    ->name('vendor.badge');

// Vertical landing pages — competitive-audit-driven, target long-tail
// queries competitors currently rank on. Data-driven from the product
// catalog with a hero + intro + filtered table.
Route::get('/blends', [\App\Http\Controllers\Frontend\LandingPageController::class, 'blends'])->name('landing.blends');
Route::get('/skincare', [\App\Http\Controllers\Frontend\LandingPageController::class, 'skincare'])->name('landing.skincare');
Route::get('/bulk', [\App\Http\Controllers\Frontend\LandingPageController::class, 'bulk'])->name('landing.bulk');
Route::get('/testing-labs', [\App\Http\Controllers\Frontend\LandingPageController::class, 'testingLabs'])->name('landing.testing-labs');

// Position pages targeting competitor branded queries.
Route::get('/vs/{slug}', [\App\Http\Controllers\Frontend\VsCompetitorController::class, 'show'])
    ->where('slug', '[a-z0-9\-]+')
    ->name('vs.competitor');

Route::get('/vendors', [BrandsController::class, 'index'])->name('vendors.public');
// /shop/{slug} redirects to the rich brand products page
Route::get('/shop/{vendor_name}', function ($vendor_name) {
    return redirect("/brand/{$vendor_name}", 301);
})->name('shop.public');
Route::get('/product/{id}/{slug}', [\App\Http\Controllers\ProductController::class, 'show'])
    ->whereNumber('id')
    ->name('product.public');
// Slash slugs from before 2026-11-13 (/product/Selank/Semax). The
// one-segment product.show route never matched them, so they 404ed.
// Registered after every numeric /product route; known ones 301 to the
// renamed listing and anything else still 404s.
Route::get('/product/{legacy}', function (\Illuminate\Http\Request $request, string $legacy) {
    $category = \App\Support\LegacyCategorySlug::find($legacy);
    if (! $category) {
        abort(404);
    }
    $qs = $request->getQueryString();

    return redirect('/product/'.rawurlencode((string) $category->slug).($qs ? '?'.$qs : ''), 301);
})->where('legacy', '[^/]+(?:/[^/]+)+')->name('product.legacy-slash');

// Banner-slot analytics — generic; any slot can be tracked whether or not it maps to a Banner row.
Route::post('/api/banner-events/impressions', [\App\Http\Controllers\Api\BannerEventController::class, 'impressions']);
Route::post('/api/banner-events/click', [\App\Http\Controllers\Api\BannerEventController::class, 'click']);

// Discord bot JSON API — bearer-token protected via BotApiAuth middleware.
// Consumed only by the Node bot running on the same droplet.
// QuietOldDiscordBot answers an old, never-restarted bot's feed calls with nothing.
Route::middleware(['bot.api', \App\Http\Middleware\QuietOldDiscordBot::class])->prefix('api/bot')->group(function () {
    Route::get('/health', [\App\Http\Controllers\Api\BotController::class, 'health']);
    Route::get('/products/search', [\App\Http\Controllers\Api\BotController::class, 'search']);
    Route::get('/vendors', [\App\Http\Controllers\Api\BotController::class, 'vendors']);
    Route::get('/compare', [\App\Http\Controllers\Api\BotController::class, 'compare']);
    Route::get('/price-drops', [\App\Http\Controllers\Api\BotController::class, 'priceDrops']);
    Route::get('/new-products', [\App\Http\Controllers\Api\BotController::class, 'newProducts']);
    Route::get('/reviews', [\App\Http\Controllers\Api\BotController::class, 'reviews']);
    Route::get('/blog-of-day', [\App\Http\Controllers\Api\BotController::class, 'blogOfDay']);
    Route::get('/promo-codes', [\App\Http\Controllers\Api\BotController::class, 'promoCodes']);
});

// Vendor Push API — Path 2 on /vendors/integration. Bearer-token auth via
// VendorApiAuth middleware; token identifies the brand. Vendors push their
// live catalog and we upsert by (brand_id, external_id).
Route::middleware(['vendor.api', 'throttle:60,1'])->prefix('api/vendor')->group(function () {
    Route::get('/products', [\App\Http\Controllers\Api\VendorProductsController::class, 'index']);
    Route::post('/products', [\App\Http\Controllers\Api\VendorProductsController::class, 'store']);
    Route::post('/products/bulk', [\App\Http\Controllers\Api\VendorProductsController::class, 'bulk']);
    Route::delete('/products/{external_id}', [\App\Http\Controllers\Api\VendorProductsController::class, 'destroy'])
        ->where('external_id', '.*');
});

// Bare slash-blend aliases. /encyclopedia/Selank/Semax already 301s to
// compare; /Selank/Semax (no prefix) did not match a route and 404ed.
// Registered after every real two- and three-segment route. Unknown
// pairs still 404 — this does not invent encyclopedia pages.
$bareBlend = function (string $a, string $b, ?string $c = null) {
    $segments = [$a, $b];
    if ($c !== null && $c !== '') {
        $segments[] = $c;
    }
    $target = \App\Models\ProductCategory::bareBlendRedirectPath($segments);
    if (! $target) {
        abort(404);
    }

    return redirect($target, 301);
};
// Segments keep leading/trailing spaces. "BPC-157 / TB500 / Cartalax"
// arrives as three path pieces, and trimming them stops the stored slug
// from matching. Anything that is not a known blend still 404s.
$blendSegment = '[^/]+';
Route::get('/{a}/{b}', $bareBlend)
    ->where(['a' => $blendSegment, 'b' => $blendSegment])
    ->name('blend.bare');
Route::get('/{a}/{b}/{c}', $bareBlend)
    ->where(['a' => $blendSegment, 'b' => $blendSegment, 'c' => $blendSegment])
    ->name('blend.bare.triple');

// Catch-all route for any other page slugs (must be last to avoid conflicts with other routes)
// This allows creating new pages dynamically without adding routes
Route::get('/{slug}', [FrontendPagesController::class, 'show'])->name('page.show')->where('slug', '[a-z0-9-]+');
