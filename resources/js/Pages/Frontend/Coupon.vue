<template>
  <Head>
    <title>{{ seo.title }}</title>
    <meta name="description" :content="seo.description" />
    <link rel="canonical" :href="seo.canonical" />
    <meta property="og:type" content="website" />
    <meta property="og:title" :content="seo.og_title" />
    <meta property="og:description" :content="seo.og_description" />
    <meta property="og:url" :content="seo.url" />
  </Head>
  <ModernLayout>
    <section class="max-w-[860px] mx-auto px-4 sm:px-5 lg:px-8 pt-10 pb-16">
      <!-- Breadcrumb -->
      <nav class="text-[12px] text-[color:var(--color-ink-subtle)] mb-6" aria-label="Breadcrumb">
        <ol class="flex items-center gap-1.5">
          <li><a href="/" class="hover:text-[color:var(--color-ink-muted)]">Home</a></li>
          <li aria-hidden="true">/</li>
          <li><a href="/vendors" class="hover:text-[color:var(--color-ink-muted)]">Vendors</a></li>
          <li aria-hidden="true">/</li>
          <li class="text-[color:var(--color-ink-muted)] font-medium">{{ brand.name }} coupon</li>
        </ol>
      </nav>

      <!-- Hero — the H1 is the exact-match query pattern -->
      <div class="flex items-center gap-4 mb-6">
        <div v-if="brand.logo" class="w-14 h-14 rounded-[10px] overflow-hidden border border-[color:var(--color-hairline)] bg-white p-1 flex-shrink-0">
          <img :src="brand.logo" :alt="brand.name" class="w-full h-full object-contain" />
        </div>
        <div class="min-w-0">
          <div class="text-[11px] uppercase tracking-[0.14em] font-semibold text-emerald-700 mb-1">Peptidemap code</div>
          <h1 class="ui-display text-3xl md:text-4xl font-semibold tracking-[-0.02em] text-[color:var(--color-ink)] leading-[1.1]">
            {{ copy?.h1 || `${brand.name} Coupon Code` }}
          </h1>
        </div>
      </div>

      <!-- Agency intro (cleaned HTML). No default intro. -->
      <div v-if="copy?.intro_html" class="ui-rich text-[15px] text-[color:var(--color-ink-muted)] leading-relaxed mb-6" v-html="copy.intro_html"></div>

      <!-- Big code card -->
      <div class="rounded-[16px] border-2 border-dashed border-emerald-400 bg-gradient-to-b from-emerald-50 to-white p-6 md:p-8 mb-4">
        <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-5">
          <div class="min-w-0">
            <div class="text-[11px] uppercase tracking-[0.14em] font-bold text-emerald-700 mb-2">Code</div>
            <div class="ui-mono font-black text-4xl md:text-5xl tracking-wider text-emerald-900 leading-none select-all break-all">{{ coupon.code }}</div>
            <p v-if="coupon.percent_off" class="mt-3 text-emerald-800 text-[14px]">
              Save <strong class="font-bold text-emerald-900">{{ coupon.percent_off }}%</strong> across
              <strong class="font-semibold">{{ coupon.product_count }} products</strong> at {{ brand.name }}.
            </p>
            <p v-else class="mt-3 text-emerald-800 text-[14px]">
              Applied at checkout across <strong class="font-semibold">{{ coupon.product_count }} products</strong>.
            </p>
          </div>
          <div class="flex flex-col gap-2 w-full md:w-auto md:min-w-[220px]">
            <button
              type="button"
              @click="copyCode"
              class="ui-focus inline-flex items-center justify-center gap-2 h-11 px-5 rounded-[10px] bg-emerald-600 hover:bg-emerald-700 text-white text-[14px] font-semibold transition-colors shadow-sm"
            >
              <svg v-if="!copied" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><rect width="14" height="14" x="8" y="8" rx="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>
              <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
              {{ copied ? 'Copied' : 'Copy code' }}
            </button>
            <a
              v-if="coupon.affiliate_url"
              :href="coupon.affiliate_url"
              target="_blank"
              rel="noopener sponsored"
              class="ui-focus inline-flex items-center justify-center gap-1.5 h-11 px-5 rounded-[10px] border border-emerald-600 text-emerald-800 hover:bg-emerald-50 text-[14px] font-semibold transition-colors"
            >
              Shop {{ brand.name }}
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
            </a>
          </div>
        </div>
      </div>

      <!-- Live sales: a coupon boost or a storefront promotion. Each shows
           only while it runs; then the standing offer above is all there is. -->
      <div
        v-for="(sale, i) in sales"
        :key="`sale-${i}`"
        class="rounded-[12px] border border-amber-300 bg-amber-50 px-4 py-3 mb-3 text-[14px] leading-relaxed text-amber-950"
      >
        <strong class="font-semibold">Current {{ brand.name }} sale:</strong>
        {{ sale.title }}<template v-if="sale.code"> with code <span class="ui-mono font-semibold">{{ sale.code }}</span></template><template v-if="sale.ends_label"> until {{ sale.ends_label }}</template>.
        <span v-if="sale.detail" class="text-amber-900"> {{ sale.detail }}</span>
      </div>

      <!-- Facts with their source: the last code check, rating, approved
           claims, and what the vendor states about itself. -->
      <div v-if="facts.length" class="grid grid-cols-2 md:grid-cols-4 gap-2.5 mt-5 mb-8">
        <div
          v-for="f in facts"
          :key="f.title"
          class="rounded-[10px] border border-[color:var(--color-hairline)] bg-white px-3.5 py-3"
        >
          <div class="text-[13px] font-semibold text-[color:var(--color-ink)] leading-snug">{{ f.title }}</div>
          <div class="text-[11.5px] text-[color:var(--color-ink-subtle)] mt-0.5 leading-snug">{{ f.detail }}</div>
        </div>
      </div>

      <!-- How to use -->
      <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-10" :class="{ 'mt-6': !facts.length }">
        <div class="rounded-[12px] border border-[color:var(--color-hairline)] bg-white p-4">
          <div class="ui-mono text-[11px] text-[color:var(--color-ink-subtle)] mb-1">Step 1</div>
          <div class="text-[13px] font-semibold text-[color:var(--color-ink)]">Copy the code</div>
          <p class="text-[12px] text-[color:var(--color-ink-muted)] mt-1 leading-relaxed">Tap the copy button above. Code is <span class="ui-mono font-semibold">{{ coupon.code }}</span>.</p>
        </div>
        <div class="rounded-[12px] border border-[color:var(--color-hairline)] bg-white p-4">
          <div class="ui-mono text-[11px] text-[color:var(--color-ink-subtle)] mb-1">Step 2</div>
          <div class="text-[13px] font-semibold text-[color:var(--color-ink)]">Shop {{ brand.name }}</div>
          <p class="text-[12px] text-[color:var(--color-ink-muted)] mt-1 leading-relaxed">Add products to your cart at the {{ brand.name }} storefront.</p>
        </div>
        <div class="rounded-[12px] border border-[color:var(--color-hairline)] bg-white p-4">
          <div class="ui-mono text-[11px] text-[color:var(--color-ink-subtle)] mb-1">Step 3</div>
          <div class="text-[13px] font-semibold text-[color:var(--color-ink)]">Paste at checkout</div>
          <p class="text-[12px] text-[color:var(--color-ink-muted)] mt-1 leading-relaxed">
            <span v-if="coupon.percent_off">{{ coupon.percent_off }}%</span>
            <span v-else>your</span> discount applies automatically.
          </p>
        </div>
      </div>

      <!-- Prices with the code applied. Product names open the product's
           page on Peptidemap (Colin, Dec 4 2026); the Shop button above is
           the way out to the store. -->
      <section v-if="prices.length" class="mb-10" aria-labelledby="coupon-prices">
        <template v-if="highlights.length">
          <div class="flex items-baseline justify-between gap-x-4 gap-y-1 mb-3 flex-wrap">
            <h2 class="text-[17px] font-semibold text-[color:var(--color-ink)]">Where {{ coupon.code }} saves the most</h2>
            <span v-if="pricesChecked" class="text-[12px] text-[color:var(--color-ink-subtle)]">Prices checked {{ pricesChecked }}</span>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-8">
            <component
              :is="p.url ? 'a' : 'div'"
              v-for="p in highlights"
              :key="p.id"
              :href="p.url"
              class="ui-focus group rounded-[12px] border border-[color:var(--color-hairline)] bg-white p-4 hover:border-emerald-300 transition-colors"
            >
              <div class="text-[14px] font-semibold text-[color:var(--color-ink)] leading-snug group-hover:text-emerald-800">{{ p.name }}</div>
              <div v-if="p.compound" class="text-[12px] text-[color:var(--color-ink-subtle)] mt-0.5">{{ p.compound }}</div>
              <div class="mt-3 flex items-baseline gap-2 flex-wrap">
                <span class="ui-mono text-[22px] font-bold text-emerald-700 leading-none">{{ money(p.final_price, p.currency) }}</span>
                <span class="ui-mono text-[13px] text-[color:var(--color-ink-subtle)] line-through">{{ money(p.price, p.currency) }}</span>
              </div>
              <div class="text-[12px] font-semibold text-emerald-700 mt-1.5">You save {{ money(p.saves, p.currency) }}</div>
            </component>
          </div>
        </template>

        <div class="flex items-baseline justify-between gap-x-4 gap-y-1 mb-3 flex-wrap">
          <h2 id="coupon-prices" class="text-[17px] font-semibold text-[color:var(--color-ink)]">
            {{ hasCodePrices ? `Every ${brand.name} price with code ${coupon.code}` : `Every ${brand.name} price` }}
          </h2>
          <span v-if="pricesChecked && !highlights.length" class="text-[12px] text-[color:var(--color-ink-subtle)]">Prices checked {{ pricesChecked }}</span>
        </div>
        <!-- Phones get two columns: the product, and the price with the
             code with the price before it struck through underneath.
             Up to 50 rows are in the page; rows past the first eight are
             only hidden until the button, so they are there for search
             engines. A bigger catalog links its brand page for the rest
             (agency spec, Dec 3 2026). -->
        <div ref="priceTable" class="rounded-[12px] border border-[color:var(--color-hairline)] bg-white overflow-x-auto">
          <table class="w-full text-[13px]">
            <thead class="bg-[color:var(--color-bg)] text-[10.5px] uppercase tracking-wider text-[color:var(--color-ink-subtle)]">
              <tr>
                <th scope="col" class="text-left font-semibold px-3 sm:px-4 py-2.5">Product</th>
                <th scope="col" class="hidden sm:table-cell text-left font-semibold px-3 py-2.5">Size</th>
                <th scope="col" class="text-right font-semibold px-3 py-2.5" :class="{ 'hidden sm:table-cell': hasCodePrices }">Price</th>
                <th v-if="hasCodePrices" scope="col" class="text-right font-semibold px-3 sm:px-4 md:px-3 py-2.5">With {{ coupon.code }}</th>
                <th scope="col" class="hidden md:table-cell text-right font-semibold px-4 py-2.5">{{ hasCodePrices ? `Per mg with ${coupon.code}` : 'Per mg' }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[color:var(--color-hairline)]">
              <tr v-for="(p, i) in prices" v-show="showAllPrices || i < PRICE_PREVIEW" :key="p.id">
                <td class="px-3 sm:px-4 py-2.5 align-top">
                  <a
                    v-if="p.url"
                    :href="p.url"
                    class="font-medium text-[color:var(--color-ink)] hover:text-[color:var(--color-accent-700)] hover:underline [overflow-wrap:anywhere]"
                  >{{ p.name }}</a>
                  <span v-else class="font-medium text-[color:var(--color-ink)] [overflow-wrap:anywhere]">{{ p.name }}</span>
                  <div v-if="p.size" class="sm:hidden text-[11.5px] text-[color:var(--color-ink-subtle)] mt-0.5 [overflow-wrap:anywhere]">{{ p.size }}</div>
                </td>
                <td class="hidden sm:table-cell px-3 py-2.5 align-top text-[color:var(--color-ink-muted)] [overflow-wrap:anywhere]">{{ p.size || '–' }}</td>
                <td
                  class="px-3 py-2.5 align-top text-right ui-mono whitespace-nowrap"
                  :class="hasCodePrices ? 'hidden sm:table-cell text-[color:var(--color-ink-subtle)] line-through' : 'text-[color:var(--color-ink)] font-semibold'"
                >{{ money(p.price, p.currency) }}</td>
                <td v-if="hasCodePrices" class="px-3 sm:px-4 md:px-3 py-2.5 align-top text-right ui-mono whitespace-nowrap">
                  <div class="font-semibold text-emerald-700">{{ money(p.final_price, p.currency) }}</div>
                  <div class="sm:hidden text-[11.5px] text-[color:var(--color-ink-subtle)] line-through mt-0.5">{{ money(p.price, p.currency) }}</div>
                </td>
                <td class="hidden md:table-cell px-4 py-2.5 align-top text-right ui-mono whitespace-nowrap text-[color:var(--color-ink-muted)]">{{ p.per_mg != null ? `${money(p.per_mg, p.currency)}/mg` : '–' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-if="prices.length > PRICE_PREVIEW || pricesCapped" class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
          <button
            v-if="prices.length > PRICE_PREVIEW"
            type="button"
            :aria-expanded="showAllPrices ? 'true' : 'false'"
            @click="togglePrices"
            class="ui-focus h-9 px-4 rounded-[8px] border border-[color:var(--color-hairline)] bg-white text-[13px] font-semibold text-[color:var(--color-ink)] hover:border-[color:var(--color-accent-400)] transition-colors"
          >
            {{ showAllPrices ? 'Show fewer prices' : (pricesCapped ? 'Show more prices' : `Show all ${prices.length} prices`) }}
          </button>
          <a
            v-if="pricesCapped"
            :href="`/brand/${brand.slug}`"
            class="text-[13px] font-semibold text-[color:var(--color-accent-600)] hover:underline"
          >See all {{ pricesTotal }} {{ brand.name }} prices</a>
        </div>
        <p class="mt-3 text-[12px] text-[color:var(--color-ink-subtle)] leading-relaxed">
          <template v-if="pricesAuto">Prices update automatically from the {{ brand.name }} catalog.</template>
          <template v-else>Prices come from the {{ brand.name }} catalog.</template>
          Per mg is shown where the vial size is listed in mg.
          <template v-if="!hasCodePrices"> Code {{ coupon.code }} applies at checkout.</template>
        </p>
      </section>

      <!-- Email me when this vendor has a sale or cuts prices (Dec 8 2026). -->
      <PriceAlertSignup
        class="mb-10"
        kind="vendor"
        :slug="brand.slug"
        :name="brand.name"
        source="coupon"
      />

      <!-- Lab testing and vendor-supplied COAs. Peptidemap tests nothing;
           the copy says where each claim comes from. Only once at least one
           COA is uploaded (agency spec: no data, no section). -->
      <section v-if="testing.coas.length" class="mb-10">
        <h2 class="text-[17px] font-semibold text-[color:var(--color-ink)] mb-2">{{ brand.name }} lab testing and COAs</h2>
        <p class="text-[13.5px] text-[color:var(--color-ink-muted)] leading-relaxed">
          <template v-if="testingStatement">{{ testingStatement }} </template>
          {{ testingStatement ? 'A COA' : 'A certificate of analysis (COA)' }} is the lab's report on a batch: what was tested, the purity result and the test date.
          These COAs are supplied by {{ brand.name }}. Peptidemap does not test products.
        </p>
        <p v-if="testing.notes" class="mt-3 border-l-2 border-[color:var(--color-hairline)] pl-3 text-[13px] text-[color:var(--color-ink-muted)] leading-relaxed">
          <span class="font-semibold text-[color:var(--color-ink)]">From {{ brand.name }}:</span> {{ testing.notes }}
        </p>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-4">
          <!-- Each card opens the full COA: the image, or the PDF. A PDF
               shows a picture of its first page when one was uploaded. -->
          <a
            v-for="c in testing.coas"
            :key="c.id"
            :href="c.file_url || c.image_url"
            target="_blank"
            rel="noopener"
            class="ui-focus group rounded-[12px] border border-[color:var(--color-hairline)] bg-white overflow-hidden hover:border-[color:var(--color-accent-400)] transition-colors"
          >
            <div class="aspect-[3/4] bg-[color:var(--color-bg)] overflow-hidden">
              <img
                v-if="c.image_url"
                :src="c.image_url"
                :alt="`${c.compound} certificate of analysis from ${brand.name}`"
                loading="lazy"
                class="w-full h-full object-cover object-top transition-transform group-hover:scale-[1.02]"
              />
              <div v-else class="w-full h-full flex flex-col items-center justify-center gap-2 text-[color:var(--color-ink-subtle)] group-hover:text-[color:var(--color-accent-600)] transition-colors">
                <svg class="w-10 h-10" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M9 13h6M9 17h4"/></svg>
                <span class="text-[11px] font-semibold uppercase tracking-[0.14em]">Open PDF</span>
              </div>
            </div>
            <div class="p-3">
              <div class="text-[13px] font-semibold text-[color:var(--color-ink)] leading-snug">{{ c.compound }}</div>
              <div class="text-[11.5px] text-[color:var(--color-ink-subtle)] mt-0.5 leading-snug">{{ coaLine(c) }}<template v-if="c.is_pdf && c.image_url"> · PDF</template></div>
            </div>
          </a>
        </div>
      </section>

      <!-- About. Agency page copy replaces the default block (Colin 10/21:
           every coupon page needs its own body text). -->
      <div v-if="copy?.body_html" class="edu-article mb-10 pb-8 border-b border-[color:var(--color-hairline)]" v-html="copy.body_html"></div>
      <section v-else-if="brand.description || aboutRows.length" class="mb-10 pb-8 border-b border-[color:var(--color-hairline)]">
        <h2 class="text-[17px] font-semibold text-[color:var(--color-ink)] mb-2">About {{ brand.name }}</h2>
        <p v-if="brand.description" class="text-[13.5px] text-[color:var(--color-ink-muted)] leading-relaxed whitespace-pre-line">{{ brand.description }}</p>
        <dl v-if="aboutRows.length" class="mt-4 space-y-1.5 text-[13px]">
          <div v-for="r in aboutRows" :key="r.label" class="flex flex-wrap gap-x-1.5">
            <dt class="font-semibold text-[color:var(--color-ink)]">{{ r.label }}:</dt>
            <dd class="text-[color:var(--color-ink-muted)]">{{ r.value }}</dd>
          </div>
        </dl>
        <p v-if="compareLinks.length" class="mt-4 text-[13px] text-[color:var(--color-ink-muted)] leading-relaxed">
          Compare {{ brand.name }} on price:
          <template v-for="(l, i) in compareLinks" :key="l.url">
            <a :href="l.url" class="text-[color:var(--color-accent-600)] hover:underline">{{ l.name }} prices{{ i === 0 ? ' across every vendor' : '' }}</a>,
          </template>
          or the full <a :href="`/brand/${brand.slug}`" class="text-[color:var(--color-accent-600)] hover:underline">{{ brand.name }} vendor profile</a>.
        </p>
      </section>

      <!-- FAQs. Agency FAQs replace the default questions; the page sends the
           same list as FAQPage JSON-LD. -->
      <section id="faq" class="mb-10">
        <h2 class="text-[17px] font-semibold text-[color:var(--color-ink)] mb-3">{{ brand.name }} coupon code FAQs</h2>
        <div class="rounded-[12px] border border-[color:var(--color-hairline)] bg-white divide-y divide-[color:var(--color-hairline)]">
          <template v-if="copy?.faqs?.length">
            <details v-for="(faq, i) in copy.faqs" :key="i" class="group" :open="i === 0">
              <summary :class="FAQ_SUMMARY">
                <h3 class="text-[14px] font-semibold leading-snug">{{ faq.question }}</h3>
                <svg :class="FAQ_CHEVRON" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
              </summary>
              <p :class="FAQ_ANSWER">{{ faq.answer }}</p>
            </details>
          </template>
          <template v-else>
            <details class="group" open>
              <summary :class="FAQ_SUMMARY">
                <h3 class="text-[14px] font-semibold leading-snug">Is the {{ brand.name }} coupon code {{ coupon.code }} legit?</h3>
                <svg :class="FAQ_CHEVRON" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
              </summary>
              <p :class="FAQ_ANSWER">
                {{ coupon.code }} is the code {{ brand.name }} supplied to Peptidemap. {{ codeCheckLine }}
                <span v-if="coupon.percent_off">The vendor lists it as {{ coupon.percent_off }}% off; confirm at checkout.</span>
              </p>
            </details>
            <details class="group">
              <summary :class="FAQ_SUMMARY">
                <h3 class="text-[14px] font-semibold leading-snug">Does the discount combine with other promotions?</h3>
                <svg :class="FAQ_CHEVRON" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
              </summary>
              <p :class="FAQ_ANSWER">
                {{ brand.name }} may run additional sitewide sales; those usually combine with {{ coupon.code }}. Their <a :href="'/brand/' + brand.slug" class="text-[color:var(--color-accent-600)] hover:underline">storefront page</a> shows any live promotions.
              </p>
            </details>
            <details v-if="coupon.lowest_price" class="group">
              <summary :class="FAQ_SUMMARY">
                <h3 class="text-[14px] font-semibold leading-snug">Which {{ brand.name }} listings have the lowest listed price?</h3>
                <svg :class="FAQ_CHEVRON" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
              </summary>
              <p :class="FAQ_ANSWER">
                The lowest-priced active product from {{ brand.name }} on Peptidemap is <strong class="ui-mono text-[color:var(--color-ink)]">{{ money(coupon.lowest_price, prices[0]?.currency) }}</strong> — code {{ coupon.code }} applies on top.
              </p>
            </details>
            <details class="group">
              <summary :class="FAQ_SUMMARY">
                <h3 class="text-[14px] font-semibold leading-snug">Is {{ brand.name }} legitimate?</h3>
                <svg :class="FAQ_CHEVRON" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
              </summary>
              <p :class="FAQ_ANSWER">
                {{ brand.name }} is a Peptidemap-listed vendor. Read reviews and browse their full catalog on the
                <a :href="'/brand/' + brand.slug" class="text-[color:var(--color-accent-600)] hover:underline">{{ brand.name }} storefront</a>.
              </p>
            </details>
          </template>
        </div>
      </section>

      <!-- Four other vendors' coupon pages, the same four on every visit
           and spread so each page gets links (CouponController::moreCodes),
           biggest discount first. -->
      <section v-if="moreCodes.length" class="mb-8">
        <h2 class="text-[17px] font-semibold text-[color:var(--color-ink)] mb-3">More peptide vendor coupon codes</h2>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-2.5">
          <a
            v-for="m in moreCodes"
            :key="m.slug"
            :href="`/coupon/${m.slug}`"
            class="ui-focus flex items-center justify-between gap-2 rounded-[10px] border border-[color:var(--color-hairline)] bg-white px-3.5 py-3 hover:border-[color:var(--color-accent-400)] transition-colors"
          >
            <span class="min-w-0 text-[13px] font-semibold text-[color:var(--color-ink)] leading-snug">{{ m.name }}</span>
            <span class="ui-mono text-[12px] font-semibold text-emerald-700 flex-shrink-0">{{ m.percent ? `${m.percent}% off` : m.code }}</span>
          </a>
        </div>
        <a href="/deals" class="inline-block mt-3 text-[13px] font-semibold text-[color:var(--color-accent-600)] hover:underline">See all vendor coupon codes</a>
      </section>

      <p class="mt-10 text-[11px] text-[color:var(--color-ink-subtle)] leading-relaxed">
        All products for research use only (RUO). Peptidemap may earn a commission when you use this code.
      </p>
    </section>
  </ModernLayout>
</template>

<script setup>
import { ref, computed, nextTick } from 'vue'
import { Head } from '@inertiajs/vue3'
import ModernLayout from '@/Pages/Layouts/ModernLayout.vue'
import PriceAlertSignup from '@/components/PriceAlertSignup.vue'

const props = defineProps({
  brand: { type: Object, required: true },
  coupon: { type: Object, required: true },
  seo: { type: Object, required: true },
  // Agency copy: { h1, intro_html, body_html, faqs } or null.
  copy: { type: Object, default: null },
  // [{ title, code, ends_label, detail }] for sales running now.
  sales: { type: Array, default: () => [] },
  // [{ title, detail }], each detail naming its source.
  facts: { type: Array, default: () => [] },
  // 'Dec 4, 2026': the last day the code was applied at checkout, within
  // 30 days, or null.
  codeVerified: { type: String, default: null },
  // The first 50 listings, most expensive first: { id, url, name, compound,
  // size, price, final_price, saves, per_mg, currency }. url is the
  // product's page on Peptidemap, or null.
  prices: { type: Array, default: () => [] },
  // Every listing, counted; more than prices.length when the table is cut.
  pricesTotal: { type: Number, default: 0 },
  // The three listings the code saves most on, from every listing; empty
  // when the code changes no price. Same row shape as prices.
  highlights: { type: Array, default: () => [] },
  // The last import, sync or check by hand, whichever is newest, or null.
  pricesChecked: { type: String, default: null },
  // An import or sync refreshed these prices in the last 30 days.
  pricesAuto: { type: Boolean, default: false },
  testing: { type: Object, default: () => ({ lab_tested: false, coa_per_batch: false, notes: null, coas: [] }) },
  about: { type: Object, default: () => ({}) },
  compareLinks: { type: Array, default: () => [] },
  moreCodes: { type: Array, default: () => [] },
})

const PRICE_PREVIEW = 8
const FAQ_SUMMARY = 'ui-focus flex items-center justify-between gap-3 cursor-pointer list-none px-4 py-3.5 text-[color:var(--color-ink)] hover:bg-[color:var(--color-bg)] [&::-webkit-details-marker]:hidden'
const FAQ_CHEVRON = 'w-4 h-4 flex-shrink-0 text-[color:var(--color-ink-subtle)] transition-transform group-open:rotate-180'
const FAQ_ANSWER = 'px-4 pb-4 text-[13.5px] text-[color:var(--color-ink-muted)] leading-relaxed whitespace-pre-line'

const showAllPrices = ref(false)

// A string, not v-if blocks: whitespace after a <template> before the
// <span> that follows is dropped, which ran the two sentences together.
const codeCheckLine = computed(() => props.codeVerified
  ? `Peptidemap last confirmed it works at checkout on ${props.codeVerified}.`
  : 'Peptidemap does not test codes — confirm the discount at checkout.')

// The code changes at least one price (it has a known %). The server sends
// highlights only then.
const hasCodePrices = computed(() => props.highlights.length > 0)

// More listings than the page holds: the button shows the rest of the 50
// and a link opens the brand page for all of them.
const pricesCapped = computed(() => props.pricesTotal > props.prices.length)

const priceTable = ref(null)

// "Show fewer" from the bottom of a long table would leave the reader far
// below it, so bring the table's top back into view.
function togglePrices() {
  const collapsing = showAllPrices.value
  showAllPrices.value = !collapsing
  if (!collapsing) return
  nextTick(() => {
    const top = priceTable.value?.getBoundingClientRect().top
    if (top != null && top < 0) window.scrollBy({ top: top - 96 })
  })
}

function money(value, symbol) {
  const n = Number(value)
  if (!Number.isFinite(n)) return ''
  return `${symbol || '$'}${n.toFixed(2)}`
}

const testingStatement = computed(() => {
  const name = props.brand.name
  const lab = props.testing?.lab_tested
  const coa = props.testing?.coa_per_batch
  if (lab && coa) return `${name} states that its products are third-party lab tested and that a certificate of analysis (COA) is issued with every batch.`
  if (lab) return `${name} states that its products are third-party lab tested.`
  if (coa) return `${name} states that a certificate of analysis (COA) is issued with every batch.`
  return ''
})

function coaLine(c) {
  return [c.lab, c.purity, c.tested_on_label].filter(Boolean).join(' · ') || `Supplied by ${props.brand.name}`
}

// Default About facts (agency body copy replaces the whole block).
const aboutRows = computed(() => {
  const a = props.about || {}
  const rows = []
  if (a.founded && a.based_in) rows.push({ label: 'Founded', value: `${a.founded}, based in ${a.based_in}` })
  else if (a.founded) rows.push({ label: 'Founded', value: String(a.founded) })
  else if (a.based_in) rows.push({ label: 'Based in', value: capitalize(a.based_in) })
  if (a.ships_to) rows.push({ label: 'Ships to', value: capitalize(a.ships_to) + (a.shipping ? `. ${a.shipping}` : '') })
  else if (a.shipping) rows.push({ label: 'Shipping', value: a.shipping })
  if (a.payment) rows.push({ label: 'Payment', value: a.payment })
  if (a.returns) rows.push({ label: 'Returns', value: a.returns })
  if (a.catalog) {
    const { count, min, max, currency } = a.catalog
    const range = min === max
      ? `${money(min, currency)}`
      : `${money(min, currency)} to ${money(max, currency)}`
    rows.push({
      label: 'Catalog',
      value: `${count} product${count === 1 ? '' : 's'}, ${range}${hasCodePrices.value ? ' before the code' : ''}`,
    })
  }
  return rows
})

function capitalize(s) {
  return s ? s.charAt(0).toUpperCase() + s.slice(1) : s
}

const copied = ref(false)
function copyCode() {
  try {
    navigator.clipboard?.writeText(props.coupon.code)
  } catch (_) { /* clipboard blocked — user can still select-all */ }
  copied.value = true
  setTimeout(() => (copied.value = false), 2000)
}
</script>
