<template>
  <ModernLayout>
    <!-- Vendor Detail -->
    <div class="min-h-screen">
      <!-- Owner-editing banner — only shows to the logged-in vendor viewing
           their own storefront. Announces that inline-edit controls will
           appear as they hover over supported fields. -->
      <div v-if="brand.is_owner" class="bg-indigo-50 border-b border-indigo-200">
        <div class="max-w-[1280px] mx-auto px-5 lg:px-10 py-2 flex items-center justify-between gap-4">
          <div class="flex items-center gap-2 text-[12px] text-indigo-900">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
            <strong>You're viewing your own storefront.</strong>
            Hover over your description, shipping, or returns to inline-edit — click "Edit", change it, save.
          </div>
          <a href="/vendor/dashboard" class="text-[12px] text-indigo-700 hover:text-indigo-900 underline">Full dashboard →</a>
        </div>
      </div>

      <!-- Vendor header -->
      <div class="border-b border-[color:var(--color-hairline)] bg-white">
        <div class="max-w-[1280px] mx-auto px-5 lg:px-10 py-5 lg:py-6">
          <!-- Top row: logo + name + CTAs -->
          <div class="flex items-center gap-4 mb-3">
            <!-- Logo: fixed height, width follows the logo's shape (up to
                 160px) so wide wordmarks stay readable. Above the fold, so
                 it loads eagerly. -->
            <VendorLogo
              :src="brand.logo"
              :name="brand.name"
              :alt="brand.name"
              size="header"
              shape="wide"
              :max-width="160"
              radius="none"
              eager
            />

            <!-- Name + trust line -->
            <div class="flex-1 min-w-0">
              <h1 class="ui-display text-xl lg:text-3xl font-semibold tracking-tight text-[color:var(--color-ink)]">{{ brand.h1 || brand.name }}</h1>
              <!-- Trust line (vendor page spec, Dec 7 2026, section 2): who and
                   where the vendor is, each review source that counts (the
                   server's RatingSources check) and when prices were last
                   checked. A part with no data is left out. Each part draws
                   its own leading bar (.vendor-trust-part), so on a phone no
                   bar is left dangling where the line wraps. -->
              <div class="vendor-trust mt-1 text-[12px] lg:text-[13px] text-[color:var(--color-ink-muted)]">
                <div>
                  <span v-if="trust.facts && trust.facts.length" class="vendor-trust-part break-words">{{ trust.facts.join(' · ') }}</span>
                  <span v-for="s in (trust.sources || [])" :key="s.key" class="vendor-trust-part">
                    <a v-if="s.url && s.url.startsWith('#')" :href="s.url" class="text-[color:var(--color-accent-700)] hover:underline">{{ s.label }}</a>
                    <a v-else-if="s.url" :href="s.url" target="_blank" rel="nofollow noopener noreferrer" class="text-[color:var(--color-accent-700)] hover:underline">{{ s.label }}</a>
                    <span v-else class="text-[color:var(--color-ink)]">{{ s.label }}</span>
                  </span>
                  <span v-if="trust.checked" class="vendor-trust-part">{{ trust.checked }}</span>
                  <span v-if="brand.contact_email" class="vendor-trust-part hidden sm:inline-flex items-center gap-1 break-all">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="m22 7-8.991 5.727a2 2 0 01-2.009 0L2 7"/><rect x="2" y="4" width="20" height="16" rx="2"/></svg>
                    {{ brand.contact_email }}
                  </span>
                </div>
              </div>
              <!-- Verified badges — cGMP / independent testing, only when
                   the vendor has APPROVED claims. Managed via the
                   admin certification queue; see docs/vendor-certifications.md. -->
              <div v-if="brand.verified_badges && brand.verified_badges.length" class="flex flex-wrap gap-1.5 mt-2">
                <span
                  v-for="b in brand.verified_badges"
                  :key="b.type"
                  class="inline-flex items-center gap-1 text-[10px] lg:text-[11px] font-semibold uppercase tracking-wide text-emerald-800 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-full"
                  :title="b.type === 'cgmp' ? 'cGMP (vendor-reported)' : `${b.label} (vendor-submitted)`"
                >
                  <svg class="w-3 h-3 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
                  {{ b.label }}
                </span>
              </div>

              <!-- Tagline — inline-editable one-liner. Sits BELOW the
                   reviews/location bar so it reads as a hook line rather
                   than a subtitle on the name. -->
              <div v-if="brand.tagline || brand.is_owner" class="mt-1.5">
                <InlineEditField
                  v-if="brand.is_owner"
                  :model-value="brand.tagline"
                  field="tagline"
                  label="tagline"
                  placeholder="Add a one-line tagline"
                  :owner="true"
                  :brand-slug="brand.slug"
                  @update:model-value="brand.tagline = $event"
                >
                  <template #default="{ value }">
                    <span class="text-[12px] lg:text-[14px] text-[color:var(--color-ink-muted)] italic">{{ value || 'Add a one-line tagline' }}</span>
                  </template>
                </InlineEditField>
                <span v-else-if="brand.tagline" class="text-[12px] lg:text-[14px] text-[color:var(--color-ink-muted)] italic">{{ brand.tagline }}</span>
              </div>
            </div>

            <!-- Visit button (desktop) -->
            <a
              :href="brand.affiliate_visit_url || brand.shop_url || '#'"
              :target="(brand.affiliate_visit_url || brand.shop_url) ? '_blank' : '_self'"
              rel="noopener noreferrer nofollow sponsored"
              @click="trackVisitWebsite"
              class="ui-focus hidden md:inline-flex items-center gap-2 h-10 lg:h-11 px-5 lg:px-6 text-[13px] lg:text-[14px] font-semibold text-white bg-gradient-to-b from-[#0284C7] to-[#0369A1] shadow-[inset_0_1px_0_rgba(255,255,255,0.18),0_1px_2px_rgba(10,11,14,0.08),0_8px_20px_-8px_rgba(2,132,199,0.4)] hover:-translate-y-[1px] transition-all flex-shrink-0"
            >
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17L17 7M17 7H7M17 7v10"/></svg>
              Visit website
            </a>

            <!-- Coupon (desktop) — periodically wiggles to draw attention.
                 The small coupon-page link sits absolute below the button so
                 the parent CTA row's vertical centering stays balanced with
                 the Visit website button next to it. -->
            <div class="hidden md:inline-block relative flex-shrink-0">
              <button
                @click="copyDiscountCode"
                class="pmap-coupon-shake ui-focus group inline-flex items-center gap-3 h-10 lg:h-11 px-4 lg:px-5 border-2 border-dashed border-emerald-300 bg-emerald-50 hover:border-emerald-400 hover:bg-emerald-100 transition-all"
              >
                <span class="text-[9px] lg:text-[10px] uppercase tracking-[0.1em] font-semibold text-emerald-600">Coupon</span>
                <span class="ui-mono text-[15px] lg:text-[18px] font-bold text-emerald-800 tracking-widest">{{ brand.discount_code || 'PMAP' }}</span>
                <svg class="w-3.5 h-3.5 text-emerald-500 group-hover:text-emerald-700 transition-colors" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg>
              </button>
              <!-- Jake 11/10: /coupon/{slug} pages were orphans off the sitemap. -->
              <a
                v-if="brand.has_coupon_page"
                :href="`/coupon/${brand.slug}`"
                class="absolute left-1/2 -translate-x-1/2 top-full mt-1 whitespace-nowrap text-[11px] font-semibold text-emerald-700 hover:text-emerald-900 hover:underline"
              >All coupons &amp; deals &rarr;</a>
            </div>
          </div>

          <!-- Mobile trust row: the location line is hidden at phone width
               and shipping/testing details sit below the product grid, so
               surface the essentials right under the vendor name. -->
          <div v-if="mobileTrustChips.length" class="md:hidden flex flex-wrap gap-1.5 mb-3">
            <span
              v-for="chip in mobileTrustChips"
              :key="chip.key"
              :title="chip.title || null"
              :class="[
                'inline-flex items-center gap-1 h-6 px-2 rounded-full text-[11px] font-medium border',
                chip.tone === 'deal'
                  ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                  : 'bg-[color:var(--color-bg-soft,#f4f5f7)] border-[color:var(--color-hairline)] text-[color:var(--color-ink-muted)]',
              ]"
            >{{ chip.label }}</span>
          </div>

          <!-- The vendor's own description, always here under the name
               (Colin, Dec 9 2026); Peptidemap's summary (Brand SEO intro)
               sits in the right-hand column below. Inline-editable for the
               vendor owner; others see the truncated read-only version. -->
          <div v-if="brand.description || brand.is_owner" class="max-w-2xl mb-3 md:mb-0">
            <InlineEditField
              v-if="brand.is_owner"
              :model-value="brand.description"
              field="description"
              label="description"
              placeholder="Add a description of your business…"
              :owner="true"
              :brand-slug="brand.slug"
              :multiline="true"
              :rows="4"
              @update:model-value="brand.description = $event"
            >
              <template #default="{ value }">
                <p class="text-[13px] text-[color:var(--color-ink-muted)] leading-relaxed">{{ value ? truncateDesc(value) : '' }}</p>
              </template>
            </InlineEditField>
            <p v-else class="text-[13px] text-[color:var(--color-ink-muted)] leading-relaxed">{{ truncateDesc(brand.description) }}</p>
          </div>

          <!-- Mobile CTAs -->
          <div class="flex gap-2 md:hidden">
            <a
              :href="brand.affiliate_visit_url || brand.shop_url || '#'"
              :target="(brand.affiliate_visit_url || brand.shop_url) ? '_blank' : '_self'"
              rel="noopener noreferrer nofollow sponsored"
              @click="trackVisitWebsite"
              class="ui-focus flex-1 inline-flex items-center justify-center gap-2 h-10 text-[13px] font-semibold text-white bg-gradient-to-b from-[#0284C7] to-[#0369A1] shadow-sm"
            >
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17L17 7M17 7H7M17 7v10"/></svg>
              Visit website
            </a>
            <button
              @click="copyDiscountCode"
              class="pmap-coupon-shake ui-focus group flex-1 inline-flex items-center justify-center gap-2 h-10 border-2 border-dashed border-emerald-300 bg-emerald-50"
            >
              <span class="text-[9px] uppercase tracking-[0.08em] font-semibold text-emerald-600">Code</span>
              <span class="ui-mono text-[14px] font-bold text-emerald-800 tracking-wide">{{ brand.discount_code || 'PMAP' }}</span>
              <svg class="w-3 h-3 text-emerald-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg>
            </button>
          </div>

          <!-- Mobile coupon-page link -->
          <a
            v-if="brand.has_coupon_page"
            :href="`/coupon/${brand.slug}`"
            class="md:hidden mt-2 inline-block text-[12px] font-semibold text-emerald-700 hover:text-emerald-900"
          >All coupons &amp; deals &rarr;</a>
        </div>
      </div>

      <!-- Live stackable promotions (PMAP #3) — Julia's marketing
           promos surface as banner pills below the hero. Only renders
           when at least one is live. Each pill leads with the shape
           (Sitewide / Coupon / BOGO / Category) so the value is
           obvious in one glance. -->
      <div v-if="brand.live_promotions && brand.live_promotions.length" class="max-w-[1280px] mx-auto px-5 lg:px-10 pt-4">
        <div class="flex flex-wrap items-stretch gap-2">
          <div
            v-for="promo in brand.live_promotions"
            :key="promo.id"
            class="flex-1 min-w-[260px] max-w-full rounded-lg border border-indigo-300 bg-gradient-to-r from-indigo-50 to-white p-3 flex items-center gap-3"
          >
            <div class="flex-shrink-0 w-9 h-9 rounded-full bg-indigo-600 text-white flex items-center justify-center text-sm font-bold">
              {{ promo.percent != null ? promo.percent + '%' : '★' }}
            </div>
            <div class="min-w-0 flex-1">
              <div class="text-[13px] font-semibold text-indigo-900 truncate">{{ promo.title }}</div>
              <div class="text-[11px] text-indigo-800/80 mt-0.5 truncate">
                <span v-if="promo.code" class="ui-mono uppercase font-bold text-indigo-900">CODE {{ promo.code }}</span>
                <span v-else-if="promo.promo_type === 'nocode_sitewide'">Applied automatically</span>
                <span v-else-if="promo.promo_type === 'category' && promo.category_name">on {{ promo.category_name }}</span>
                <span v-else-if="promo.promo_type === 'bogo'">Bundle offer</span>
                <span v-if="promo.stacks_with_affiliate"> · combines with affiliate code</span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Product Listing Section -->
      <div class="max-w-[1280px] mx-auto px-5 lg:px-10 py-8 lg:py-12">
        <div :class="['grid grid-cols-1 lg:grid-cols-4 gap-6 lg:gap-8', brand.intro_html ? 'lg:grid-rows-[auto_1fr]' : '']">
          <!-- Peptidemap's summary (Brand SEO intro; cleaned HTML, "chips"
               lists render as pills). Top of the right-hand column from lg
               up, and right after the buttons on phones; first in the page
               so it is read early (Colin, Dec 9 2026: it used to replace
               the vendor's description under the name). The rows are
               "auto 1fr" so the tall main column never stretches this row. -->
          <section v-if="brand.intro_html" class="min-w-0 lg:col-start-4 lg:row-start-1" aria-label="Peptidemap's take">
            <div class="bg-white border border-gray-200 rounded-lg p-5">
              <p class="text-[11px] uppercase tracking-[0.08em] font-semibold text-[color:var(--color-ink-subtle)] mb-2">Peptidemap's take</p>
              <div class="vendor-copy vendor-intro vendor-intro-card" v-html="brand.intro_html"></div>
            </div>
          </section>
          <!-- Left Main Content Area: the vendor page spec's order (Dec 7
               2026). Every section renders only with real data. -->
          <div :class="['lg:col-span-3 min-w-0 space-y-10', brand.intro_html ? 'lg:col-start-1 lg:row-start-1 lg:row-span-2' : '']">
            <!-- Prices and the latest lab test (spec section 3). Rows past
                 the first eight stay in the page, hidden until asked for. -->
            <section v-if="priceTable" id="prices" class="scroll-mt-24" aria-labelledby="prices-heading">
              <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 mb-3">
                <h2 id="prices-heading" class="text-xl lg:text-2xl font-semibold tracking-tight text-[color:var(--color-ink)]">{{ priceTable.heading }}</h2>
                <span v-if="priceTable.checked" class="text-[12px] text-[color:var(--color-ink-muted)]">{{ priceTable.checked }}</span>
              </div>
              <div class="overflow-x-auto border border-[color:var(--color-hairline)] bg-white">
                <table class="w-full text-left text-[13px]">
                  <thead class="bg-[color:var(--color-hairline-soft)] text-[11px] uppercase tracking-[0.06em] text-[color:var(--color-ink-subtle)]">
                    <tr>
                      <th scope="col" class="px-3 py-2 font-semibold whitespace-nowrap">Product</th>
                      <th scope="col" class="px-3 py-2 font-semibold whitespace-nowrap">Price</th>
                      <th v-if="priceTable.has_code" scope="col" class="px-3 py-2 font-semibold whitespace-nowrap">With {{ priceTable.code }}</th>
                      <th scope="col" class="px-3 py-2 font-semibold whitespace-nowrap">Per mg</th>
                      <th v-if="priceTable.has_coa" scope="col" class="px-3 py-2 font-semibold whitespace-nowrap">Latest COA</th>
                      <th scope="col" class="px-3 py-2 font-semibold whitespace-nowrap">Price rank</th>
                    </tr>
                  </thead>
                  <tbody id="price-rows">
                    <tr
                      v-for="(row, i) in priceTable.rows"
                      v-show="showAllPrices || i < priceTable.visible"
                      :key="row.id"
                      class="border-t border-[color:var(--color-hairline)] align-top"
                    >
                      <th scope="row" class="px-3 py-2 font-medium whitespace-nowrap">
                        <a :href="row.url" class="text-[color:var(--color-accent-700)] hover:underline">{{ row.label }}</a>
                      </th>
                      <td class="px-3 py-2 ui-mono whitespace-nowrap" :class="priceTable.has_code ? 'line-through text-[color:var(--color-ink-subtle)]' : 'text-[color:var(--color-ink)]'">{{ row.price }}</td>
                      <td v-if="priceTable.has_code" class="px-3 py-2 ui-mono whitespace-nowrap font-semibold text-emerald-700">{{ row.final }}</td>
                      <td class="px-3 py-2 ui-mono whitespace-nowrap text-[color:var(--color-ink-muted)]">{{ row.per_mg }}</td>
                      <td v-if="priceTable.has_coa" class="px-3 py-2 min-w-[11rem]">
                        <a v-if="row.coa" :href="row.coa.url" target="_blank" rel="noopener" class="text-[color:var(--color-accent-700)] hover:underline" :title="row.coa.lab ? `Lab: ${row.coa.lab}` : null">{{ coaLabel(row.coa) }}</a>
                        <span v-else class="text-[color:var(--color-ink-subtle)]">No report on file</span>
                      </td>
                      <td class="px-3 py-2 whitespace-nowrap">
                        <a v-if="row.rank" :href="row.rank.url" class="text-[color:var(--color-accent-700)] hover:underline">{{ row.rank.label }}</a>
                        <span v-else class="text-[color:var(--color-ink-subtle)]">-</span>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-[13px]">
                <button
                  v-if="priceTable.rows.length > priceTable.visible"
                  type="button"
                  class="ui-focus h-8 px-3 font-medium text-[color:var(--color-ink)] border border-[color:var(--color-hairline)] bg-white hover:bg-[color:var(--color-hairline-soft)] transition-colors"
                  aria-controls="price-rows"
                  :aria-expanded="showAllPrices ? 'true' : 'false'"
                  @click="showAllPrices = !showAllPrices"
                >{{ showAllPrices ? 'Show fewer prices' : 'Show more prices' }}</button>
                <a v-if="priceTable.all_label" href="#all-products" class="font-semibold text-[color:var(--color-accent-700)] hover:underline">{{ priceTable.all_label }}</a>
              </div>
              <p class="mt-2 text-[12px] leading-relaxed text-[color:var(--color-ink-muted)]">{{ priceTable.footnote }}</p>
            </section>

            <!-- Every listing: search, sort, grid and pages (spec section 5).
                 "See all ... listings" above jumps here. -->
            <section id="all-products" class="scroll-mt-24">
              <LocationFilterChip />
              <!-- Products header + search -->
              <div class="flex items-center justify-between mb-4">
                <!-- No "(0)" for a vendor with no listings (spec rule 2). -->
                <h2 class="text-[11px] uppercase tracking-[0.08em] font-semibold text-[color:var(--color-ink-subtle)]">Products <span v-if="products.total > 0" class="ui-mono">({{ products.total }})</span></h2>
              </div>

              <div class="relative mb-4">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[color:var(--color-ink-subtle)]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                <input
                  v-model="searchQuery"
                  @input="handleSearchInput"
                  type="text"
                  placeholder="Search products..."
                  class="w-full h-10 pl-9 pr-4 text-sm border border-[color:var(--color-hairline)] bg-white focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15 transition-colors"
                />
              </div>

              <!-- Sort buttons — horizontal scroll on mobile -->
              <div class="flex items-center gap-1.5 mb-6 overflow-x-auto pb-1 -mx-1 px-1">
                <button
                  v-for="s in sortOptions"
                  :key="s.key"
                  @click="applySort(s.sort, s.dir)"
                  :class="[
                    'h-8 px-3 text-[12px] font-medium whitespace-nowrap transition-colors flex-shrink-0',
                    (currentSort === s.sort && (s.dir === undefined || currentSortDir === s.dir))
                      ? 'bg-[color:var(--color-ink)] text-white'
                      : 'text-[color:var(--color-ink-muted)] hover:text-[color:var(--color-ink)] hover:bg-[color:var(--color-hairline-soft)]',
                  ]"
                >
                  {{ s.label }}
                </button>
              </div>

              <!-- Product Grid — 3-up at md+ with generous spacing so each
                   product image gets room to breathe -->
              <div class="grid grid-cols-2 md:grid-cols-3 gap-3 sm:gap-4 md:gap-6">
                <ProductSimpleCard
                  v-for="product in products.data"
                  :key="product.id"
                  :product-id="product.id"
                  :name="product.display_name || product.name"
                  :image-url="product.image_url"
                  :price="product.price"
                  :discount-price="product.discount_price"
                  :rating-average="product.rating_average"
                  :rating-count="product.rating_count"
                  :product-type="product.product_type"
                  :brand-discount-percent="product.brand_discount_percent"
                  :brand-coupon-code="product.brand_coupon_code"
                  :currency-symbol="product.currency_symbol || '$'"
                  :price-per-mg="product.price_per_mg ?? null"
                  :to="productHref(product)"
                />
              </div>

              <!-- Pagination — appears once there's more than one page.
                   "wrap" keeps it inside the screen on phones. -->
              <Pagination
                v-if="products && products.last_page > 1"
                :pagination="products"
                :get-page-url="getPageUrl"
                :on-per-page-change="handlePerPageChange"
                wrap
              />
            </section>

            <!-- Page copy from Brand SEO (cleaned HTML), spec section 6. -->
            <section v-if="brand.body_html" id="about-vendor" class="scroll-mt-24">
              <div class="edu-article vendor-copy" v-html="brand.body_html"></div>
            </section>

            <!-- Similar vendors in the same country (spec section 4), this
                 vendor's row highlighted. Wide tables scroll in their box. -->
            <section v-if="similar" id="similar-vendors" class="scroll-mt-24" aria-labelledby="similar-heading">
              <h2 id="similar-heading" class="text-xl lg:text-2xl font-semibold tracking-tight text-[color:var(--color-ink)] mb-3">{{ similar.heading }}</h2>
              <div class="overflow-x-auto border border-[color:var(--color-hairline)] bg-white">
                <table class="w-full text-left text-[13px]">
                  <thead class="bg-[color:var(--color-hairline-soft)] text-[11px] uppercase tracking-[0.06em] text-[color:var(--color-ink-subtle)]">
                    <tr>
                      <th scope="col" class="px-3 py-2 font-semibold whitespace-nowrap">Vendor</th>
                      <th v-if="similar.columns.listings" scope="col" class="px-3 py-2 font-semibold whitespace-nowrap">Listings</th>
                      <th v-if="similar.columns.reference" scope="col" class="px-3 py-2 font-semibold whitespace-nowrap">{{ similar.reference_heading }}</th>
                      <th v-if="similar.columns.code" scope="col" class="px-3 py-2 font-semibold whitespace-nowrap">Code</th>
                      <th v-if="similar.columns.since" scope="col" class="px-3 py-2 font-semibold whitespace-nowrap">Selling since</th>
                      <th v-if="similar.columns.returns" scope="col" class="px-3 py-2 font-semibold whitespace-nowrap">Returns</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr
                      v-for="row in similar.rows"
                      :key="row.url"
                      :class="['border-t border-[color:var(--color-hairline)] align-top', row.self ? 'bg-sky-50' : '']"
                    >
                      <th scope="row" class="px-3 py-2 whitespace-nowrap" :class="row.self ? 'font-semibold' : 'font-medium'">
                        <a :href="row.url" class="text-[color:var(--color-accent-700)] hover:underline" :aria-current="row.self ? 'page' : null">{{ row.name }}</a>
                      </th>
                      <td v-if="similar.columns.listings" class="px-3 py-2 ui-mono whitespace-nowrap">{{ Number(row.listings).toLocaleString('en-US') }}</td>
                      <td v-if="similar.columns.reference" class="px-3 py-2 ui-mono whitespace-nowrap">{{ row.reference || '-' }}</td>
                      <td v-if="similar.columns.code" class="px-3 py-2 whitespace-nowrap">{{ row.code || '-' }}</td>
                      <td v-if="similar.columns.since" class="px-3 py-2 ui-mono whitespace-nowrap">{{ row.since || '-' }}</td>
                      <td v-if="similar.columns.returns" class="px-3 py-2 min-w-[12rem]">{{ row.returns || '-' }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <p class="mt-2 text-[12px] leading-relaxed text-[color:var(--color-ink-muted)]">
                Live from Peptidemap.
                <a v-if="similar.compare" :href="similar.compare.url" class="font-semibold text-[color:var(--color-accent-700)] hover:underline">{{ similar.compare.label }}</a>
              </p>
            </section>

            <!-- Reputation (spec section 5): one card per review source that
                 counts on the server (RatingSources). No source, no section.
                 Outside platforms are not linked unless that switch is on:
                 Colin's rule since Aug 27 / Sep 1 2026 is no links out to
                 review platforms. -->
            <section v-if="reputation" id="reputation" class="scroll-mt-24" aria-labelledby="reputation-heading">
              <h2 id="reputation-heading" class="text-xl lg:text-2xl font-semibold tracking-tight text-[color:var(--color-ink)] mb-3">Reputation</h2>
              <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
                <div
                  v-for="card in reputation.cards"
                  :key="card.key"
                  class="border border-[color:var(--color-hairline)] bg-white p-4"
                >
                  <div class="text-[13px] font-semibold text-[color:var(--color-ink)]">{{ card.name }}</div>
                  <div class="mt-1 flex items-baseline gap-1">
                    <span class="ui-mono text-2xl font-semibold text-[color:var(--color-ink)]">{{ card.rating }}</span>
                    <span class="text-[13px] text-[color:var(--color-ink-muted)]">/ 5</span>
                  </div>
                  <div class="mt-0.5 text-[12px] text-[color:var(--color-ink-muted)]">
                    {{ card.reviews }}
                    <template v-if="card.url">
                      ·
                      <a v-if="card.url.startsWith('#')" :href="card.url" class="text-[color:var(--color-accent-700)] hover:underline">view</a>
                      <a v-else :href="card.url" target="_blank" rel="nofollow noopener noreferrer" class="text-[color:var(--color-accent-700)] hover:underline">view</a>
                    </template>
                  </div>
                </div>
              </div>
              <div v-if="reputation.summary" class="mt-4">
                <h3 class="text-[15px] font-semibold text-[color:var(--color-ink)]">What reviewers mention</h3>
                <p class="mt-1 text-[14px] leading-relaxed text-[color:var(--color-ink-muted)] break-words">{{ reputation.summary }}</p>
              </div>
              <p v-if="reputation.checked" class="mt-3 text-[12px] text-[color:var(--color-ink-muted)]">{{ reputation.checked }}</p>
            </section>

            <!-- Customer reviews: Peptidemap's own and the imported ones from
                 sources that count. With none, there is no heading and no
                 empty-state line, only the way to leave the first one. -->
            <section v-if="hasReviews || canLeaveReview" id="reviews" class="scroll-mt-24">
              <h2 v-if="hasReviews" class="text-2xl text-gray-900 mb-6">Customer Reviews</h2>
              <div v-if="canLeaveReview || ownRating" class="bg-white border border-gray-200 rounded-lg p-4 sm:p-6" :class="hasReviews ? 'mb-6' : ''">

                <!-- Signed-out CTA -->
                <div v-if="!authUser" :class="ownRating ? 'mb-6' : ''" class="flex flex-wrap items-center gap-x-2 gap-y-1 px-4 py-3 bg-slate-50 border border-slate-200 rounded-lg text-sm text-slate-700">
                  <span>Have you bought from {{ brand.name }}?</span>
                  <a :href="signInHref" class="font-medium text-slate-900 underline hover:no-underline">Sign in</a>
                  <span>to leave a review ·</span>
                  <span>New here?</span>
                  <a :href="registerHref" class="font-medium text-slate-900 underline hover:no-underline">Create a free account</a>
                </div>

                <!-- Signed-in but unverified email -->
                <div v-else-if="authUser && !authUser.email_verified_at" :class="ownRating ? 'mb-6' : ''" class="flex flex-wrap items-center gap-x-2 gap-y-1 px-4 py-3 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-800">
                  <span>Verify your email before you can leave a review.</span>
                  <a href="/email/verify" class="font-medium underline hover:no-underline">Resend verification email</a>
                </div>

                <!-- Leave feedback CTA (customers only) -->
                <div v-if="isCustomer" :class="ownRating ? 'mb-6' : ''" class="space-y-3">
                  <button
                    type="button"
                    @click="showLeaveFeedback = !showLeaveFeedback"
                    class="inline-flex items-center gap-2 px-5 py-2.5 rounded-lg bg-slate-700 hover:bg-slate-600 text-white text-sm font-medium transition-colors"
                  >
                    Leave feedback?
                  </button>

                  <div v-if="showLeaveFeedback" class="mt-2 bg-white rounded-lg">
                    <VendorGrading
                      :shipping-time="0"
                      :customer-service="0"
                      :quality="0"
                      :cost="0"
                      :packaging="0"
                      :is-loading="isSubmittingReview"
                      cancel-text="Cancel"
                      @submit="handleGradingSubmit"
                      @cancel="showLeaveFeedback = false"
                    />
                  </div>
                </div>

                <!-- Overall rating: Peptidemap's own reviews only. Outside
                     sources have their own cards under Reputation. -->
                <div v-if="ownRating" class="grid grid-cols-1 md:grid-cols-2 gap-8">
                  <div class="text-center">
                    <div class="text-5xl text-gray-900 mb-2">{{ ownRating.rating }}</div>
                    <div class="flex items-center justify-center gap-1 mb-2">
                      <svg
                        v-for="i in 5"
                        :key="i"
                        xmlns="http://www.w3.org/2000/svg"
                        width="24"
                        height="24"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        :class="i <= Math.round(Number(ownRating.rating)) ? 'text-yellow-400 fill-yellow-400' : 'text-gray-300'"
                      >
                        <path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z"></path>
                      </svg>
                    </div>
                    <div class="text-gray-600">{{ ownRating.reviews }} on Peptidemap</div>
                  </div>

                  <!-- Star breakdown of the same reviews. -->
                  <div class="space-y-2">
                    <div v-for="star in 5" :key="star" class="flex items-center gap-3">
                      <span class="text-sm text-gray-600 w-12">{{ 6 - star }} stars</span>
                      <div class="flex-1 h-2 bg-gray-200 rounded-full overflow-hidden">
                        <div
                          class="h-full bg-yellow-400 transition-all"
                          :style="{ width: `${starPercent(6 - star)}%` }"
                        ></div>
                      </div>
                      <span class="text-sm text-gray-600 w-10 text-right">{{ starPercent(6 - star) }}%</span>
                    </div>
                  </div>
                </div>
              </div>

              <div v-if="reviews && reviews.length > 0" class="mt-5 space-y-4">
                <div 
                  v-for="review in reviews" 
                  :key="review.id"
                  class="bg-white border border-gray-200 rounded-lg p-6"
                >
                  <div class="flex items-start justify-between mb-4">
                    <div>
                      <div class="flex items-center gap-2 mb-2">
                        <span class="text-gray-900 font-medium">{{ review.user_name }}</span>
                        <span v-if="review.verified" class="inline-flex items-center gap-1 bg-green-100 text-green-800 px-2 py-1 rounded text-xs font-medium">
                          <svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor"><path d="M12 1l8 4v6c0 5.5-3.4 9.9-8 11-4.6-1.1-8-5.5-8-11V5l8-4z"/></svg>
                          Visited via Peptidemap
                        </span>
                      </div>
                      <div class="flex items-center gap-1">
                        <svg 
                          v-for="i in 5" 
                          :key="i" 
                          xmlns="http://www.w3.org/2000/svg" 
                          width="24" 
                          height="24" 
                          viewBox="0 0 24 24" 
                          fill="none" 
                          stroke="currentColor" 
                          stroke-width="2" 
                          stroke-linecap="round" 
                          stroke-linejoin="round" 
                          :class="i <= review.rating ? 'text-yellow-400 fill-yellow-400' : 'text-gray-300'"
                          class="lucide lucide-star w-4 h-4"
                        >
                          <path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z"></path>
                        </svg>
                      </div>
                    </div>
                    <span class="text-sm text-gray-500">{{ review.created_at }}</span>
                  </div>
                  <p class="text-gray-700 mb-2">{{ review.review }}</p>
                </div>
              </div>


              <!-- Imported reviews stay on this page. The source name is shown
                   so a Trustpilot or Reviews.io row is not presented as ours. -->
              <div v-if="externalReviewsFlat.length" class="mt-8">
                <h3 class="text-lg text-gray-900 mb-4">Customer reviews from other platforms</h3>
                <div class="space-y-4">
                  <div
                    v-for="er in externalReviewsFlat"
                    :key="`ext-${er.id}`"
                    class="bg-white border border-gray-200 rounded-lg p-5"
                  >
                    <div class="flex items-start justify-between gap-3 mb-2">
                      <div>
                        <div class="text-sm font-semibold text-gray-900">{{ er.author || 'Anonymous' }}</div>
                        <div class="text-[11px] text-gray-500">
                          <span v-if="reviewSourceLabel(er.source)">{{ reviewSourceLabel(er.source) }}</span>
                          <span v-if="reviewSourceLabel(er.source) && (er.author_location || er.published_at)"> · </span>
                          <span v-if="er.author_location">{{ er.author_location }}</span>
                          <span v-if="er.author_location && er.published_at"> · </span>
                          <span v-if="er.published_at">{{ er.published_at }}</span>
                        </div>
                      </div>
                      <div class="flex items-center gap-0.5">
                        <svg v-for="i in 5" :key="i" class="w-4 h-4" :class="i <= (er.rating || 0) ? 'text-yellow-400 fill-yellow-400' : 'text-gray-300'" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none">
                          <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2" fill="currentColor"/>
                        </svg>
                      </div>
                    </div>
                    <div v-if="er.title" class="text-sm font-semibold text-gray-900 mb-1">{{ er.title }}</div>
                    <p v-if="er.body" class="text-sm text-gray-700 leading-relaxed whitespace-pre-line">{{ er.body }}</p>
                  </div>
                </div>
              </div>
            </section>

            <!-- FAQs (spec section 1): the agency's, or the automatic ones.
                 The same list is this page's only FAQPage JSON-LD. Answers
                 are in the page while collapsed. -->
            <section v-if="brand.faqs && brand.faqs.length" id="faq" class="scroll-mt-24" aria-labelledby="faq-heading">
              <h2 id="faq-heading" class="text-xl lg:text-2xl font-semibold tracking-tight text-[color:var(--color-ink)] mb-3">{{ brand.name }} FAQs</h2>
              <div class="bg-white border border-[color:var(--color-hairline)] divide-y divide-[color:var(--color-hairline)]">
                <details v-for="(faq, i) in brand.faqs" :key="i" class="group px-4 md:px-5">
                  <summary class="ui-focus flex cursor-pointer list-none items-start justify-between gap-3 py-4 text-[15px] font-semibold text-[color:var(--color-ink)] [&::-webkit-details-marker]:hidden">
                    <span class="min-w-0 break-words">{{ faq.question }}</span>
                    <svg class="mt-1 w-4 h-4 flex-shrink-0 text-[color:var(--color-ink-subtle)] transition-transform group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                  </summary>
                  <p class="pb-4 text-[14px] text-[color:var(--color-ink-muted)] leading-relaxed whitespace-pre-line break-words">{{ faq.answer }}</p>
                </details>
              </div>
            </section>

            <!-- "Is this your company?" (spec section 6). The same on every
                 vendor page, so it says nothing about accounts. -->
            <div v-if="company" class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border border-[color:var(--color-hairline)] bg-white p-4 sm:p-5">
              <div class="min-w-0">
                <p class="text-[15px] font-semibold text-[color:var(--color-ink)]">{{ company.heading }}</p>
                <p class="mt-0.5 text-[13px] text-[color:var(--color-ink-muted)]">{{ company.text }}</p>
              </div>
              <a :href="company.url" class="ui-focus inline-flex items-center justify-center h-10 px-5 text-[13px] font-semibold text-white bg-[color:var(--color-ink)] hover:opacity-90 transition-opacity flex-shrink-0">{{ company.button }}</a>
            </div>
          </div>

          <!-- Right Sidebar (1/4), under Peptidemap's take when there is one -->
          <aside :class="['lg:col-span-1', brand.intro_html ? 'lg:col-start-4 lg:row-start-2' : '']">
            <div class="space-y-6 sticky top-24">
              <!-- Business Details Panel — now includes hours + Open/Closed
                   pill computed from structured business_hours_json. -->
              <div class="bg-white border border-gray-200 rounded-lg p-6">
                <div class="flex items-center justify-between gap-2 mb-4">
                  <h3 class="text-lg text-gray-900">Business Details</h3>
                  <span
                    v-if="openPill"
                    :class="['text-[10px] uppercase tracking-wider font-bold px-2 py-0.5 rounded-full', openPill.open ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700']"
                    :title="openPill.open && openPill.closesAt ? `Closes at ${openPill.closesAt}` : null"
                  >
                    ● {{ openPill.label }}
                  </span>
                </div>
                <!-- Structured hours — line per day, Mon → Sun -->
                <div v-if="hoursDays.length" class="mb-3 pb-3 border-b border-slate-100">
                  <div class="flex items-center gap-2 text-xs text-gray-500 mb-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    <span>Hours <span v-if="hoursTz" class="text-gray-400">· {{ hoursTz }}</span></span>
                  </div>
                  <div class="space-y-0.5 pl-6">
                    <div v-for="d in hoursDays" :key="d.day" class="flex items-center justify-between text-sm">
                      <span class="text-gray-500 w-12">{{ d.day }}</span>
                      <span :class="d.label === 'Closed' ? 'text-gray-400 italic' : 'text-gray-900'">{{ d.label }}</span>
                    </div>
                  </div>
                </div>
                <div class="space-y-3">
                  <div v-if="brand.is_owner || brand.founded_year" class="flex items-start gap-3">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-calendar w-4 h-4 text-gray-500 mt-0.5" aria-hidden="true">
                      <path d="M8 2v4"></path>
                      <rect width="18" height="18" x="3" y="4" rx="2"></rect>
                      <path d="M16 2v4"></path>
                      <path d="M3 10h18"></path>
                    </svg>
                    <div class="min-w-0 flex-1">
                      <div class="text-xs text-gray-500">Established</div>
                      <InlineEditField
                        v-if="brand.is_owner"
                        :model-value="brand.founded_year ? String(brand.founded_year) : ''"
                        field="founded_year"
                        label="year established"
                        placeholder="Year founded"
                        :owner="true"
                        :brand-slug="brand.slug"
                        @update:model-value="brand.founded_year = $event"
                      >
                        <template #default="{ value }">
                          <div class="text-sm text-gray-900">{{ value || 'Add year' }}</div>
                        </template>
                      </InlineEditField>
                      <div v-else class="text-sm text-gray-900">{{ brand.founded_year }}</div>
                    </div>
                  </div>
                  <!-- Shown only when Peptidemap's own reviews count. -->
                  <div v-if="ownRating" class="flex items-start gap-3">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-star w-4 h-4 text-gray-500 mt-0.5" aria-hidden="true">
                      <path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z"></path>
                    </svg>
                    <div>
                      <div class="text-xs text-gray-500">Rating</div>
                      <div class="text-sm text-gray-900">{{ ownRating.rating }} / 5.0 ({{ ownRating.reviews }})</div>
                    </div>
                  </div>
                  <!-- Left out rather than "0 listed" (spec rule 2). -->
                  <div v-if="products.total > 0" class="flex items-start gap-3">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-package w-4 h-4 text-gray-500 mt-0.5" aria-hidden="true">
                      <path d="M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73z"></path>
                      <polyline points="3.29 7 12 12 20.71 7"></polyline>
                      <path d="m7.5 4.27 9 5.15"></path>
                    </svg>
                    <div>
                      <div class="text-xs text-gray-500">Products</div>
                      <div class="text-sm text-gray-900">{{ products.total }} listed</div>
                    </div>
                  </div>
                  <!-- Ships to — vendor may serve more countries than
                       just their HQ. Shows as a wrapping chip row. -->
                  <div v-if="brand.ships_to && brand.ships_to.length" class="flex items-start gap-3">
                    <svg class="w-4 h-4 text-gray-500 mt-0.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                    <div class="min-w-0 flex-1">
                      <div class="text-xs text-gray-500 mb-1">Ships to</div>
                      <div class="flex flex-wrap gap-1">
                        <span v-for="c in brand.ships_to" :key="c" class="inline-flex items-center text-[11px] px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-200">{{ c }}</span>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Why Choose {brand} — structured USPs. Colin PMAP
                   Sep 16: renamed from "Highlights" because that label
                   was ambiguous and the free-text bullets panel below
                   (zero vendors populated it, defaults for everyone)
                   was redundant. USP picker is the single source. -->
              <div v-if="uspBadges.length || whyChooseBullets.length" class="bg-white border border-gray-200 rounded-lg p-6">
                <h3 class="text-lg text-gray-900 mb-3">Why Choose {{ brand.name || 'this vendor' }}?</h3>
                <!-- Bullets the SEO agency writes for this vendor. Only shown
                     when filled in; no generic defaults (Colin, Sep 22). -->
                <ul v-if="whyChooseBullets.length" class="space-y-2 text-[14px] text-gray-700 leading-relaxed" :class="uspBadges.length ? 'mb-4' : ''">
                  <li v-for="(b, i) in whyChooseBullets" :key="i" class="flex gap-2">
                    <svg class="w-4 h-4 mt-0.5 flex-shrink-0 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                    <span>{{ b }}</span>
                  </li>
                </ul>
                <div v-if="uspBadges.length" class="flex flex-wrap gap-1.5">
                  <div v-for="u in uspBadges" :key="u.key" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-indigo-50 border border-indigo-100">
                    <svg v-if="u.icon === '__US_FLAG__'" class="w-4 h-3 rounded-[1px]" viewBox="0 0 21 15" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                      <rect width="21" height="15" fill="#b22234"/>
                      <path stroke="#fff" stroke-width="1.15" d="M0 2.3h21M0 4.6h21M0 6.9h21M0 9.2h21M0 11.5h21M0 13.8h21"/>
                      <rect width="9" height="8" fill="#3c3b6e"/>
                    </svg>
                    <span v-else class="text-[14px] leading-none">{{ u.icon }}</span>
                    <span class="text-[12px] font-medium text-indigo-900 leading-none">{{ u.label }}</span>
                  </div>
                </div>
              </div>

              <!-- Certifications Panel — only rendered when the vendor has
                   actually declared certifications. Hardcoded FDA/ISO badges
                   caused IDUN to be flagged for claiming credentials they
                   don't hold; leave the panel off until we can verify per
                   vendor. -->
              <div v-if="certifications.length" class="bg-white border border-gray-200 rounded-lg p-6">
                <div class="flex items-center gap-2 mb-4">
                  <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-award w-5 h-5 text-gray-900" aria-hidden="true">
                    <path d="m15.477 12.89 1.515 8.526a.5.5 0 0 1-.81.47l-3.58-2.687a1 1 0 0 0-1.197 0l-3.586 2.686a.5.5 0 0 1-.81-.469l1.514-8.526"></path>
                    <circle cx="12" cy="8" r="6"></circle>
                  </svg>
                  <h3 class="text-lg text-gray-900">Certifications</h3>
                </div>
                <ul class="space-y-2">
                  <li v-for="cert in certifications" :key="cert" class="flex items-center gap-2">
                    <div class="w-2 h-2 rounded-full bg-green-500"></div>
                    <span class="text-sm text-gray-700">{{ cert }}</span>
                  </li>
                </ul>
              </div>

              <!-- Policies Panel -->
              <div class="bg-white border border-gray-200 rounded-lg p-6">
                <h3 class="text-lg text-gray-900 mb-4">Policies</h3>                
                <div class="space-y-4">
                  <div>
                    <div class="flex items-center gap-2 mb-2">
                      <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-truck w-4 h-4 text-blue-600" aria-hidden="true">
                        <path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"></path>
                        <path d="M15 18H9"></path>
                        <path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14"></path>
                        <circle cx="17" cy="18" r="2"></circle>
                        <circle cx="7" cy="18" r="2"></circle>
                      </svg>
                      <div class="text-sm text-gray-900">Shipping</div>
                    </div>
                    <div class="pl-6">
                      <InlineEditField
                        v-if="brand.is_owner"
                        :model-value="brand.shipping_info"
                        field="shipping_info"
                        label="shipping info"
                        placeholder="Add your shipping details…"
                        :owner="true"
                        :brand-slug="brand.slug"
                        :multiline="true"
                        :rows="3"
                        @update:model-value="brand.shipping_info = $event"
                      >
                        <template #default="{ value }">
                          <p class="text-sm text-gray-600 break-words">{{ value || `Not specified — check ${brand.name}'s site` }}</p>
                        </template>
                      </InlineEditField>
                      <p v-else class="text-sm text-gray-600 break-words">{{ props.brand.shipping_info || `Not specified — check ${props.brand.name}'s site` }}</p>
                    </div>
                  </div>
                  <div>
                    <div class="flex items-center gap-2 mb-2">
                      <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-rotate-ccw w-4 h-4 text-green-600" aria-hidden="true">
                        <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path>
                        <path d="M3 3v5h5"></path>
                      </svg>
                      <div class="text-sm text-gray-900">Returns</div>
                    </div>
                    <div class="pl-6">
                      <InlineEditField
                        v-if="brand.is_owner"
                        :model-value="brand.return_policy"
                        field="return_policy"
                        label="return policy"
                        placeholder="Add your return policy…"
                        :owner="true"
                        :brand-slug="brand.slug"
                        :multiline="true"
                        :rows="3"
                        @update:model-value="brand.return_policy = $event"
                      >
                        <template #default="{ value }">
                          <p class="text-sm text-gray-600 break-words">{{ value || `Not specified — check ${brand.name}'s site` }}</p>
                        </template>
                      </InlineEditField>
                      <p v-else class="text-sm text-gray-600 break-words">{{ props.brand.return_policy || `Not specified — check ${props.brand.name}'s site` }}</p>
                    </div>
                  </div>
                  <div>
                    <div class="flex items-center gap-2 mb-2">
                      <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-credit-card w-4 h-4 text-purple-600" aria-hidden="true">
                        <rect width="20" height="14" x="2" y="5" rx="2"></rect>
                        <line x1="2" y1="10" x2="22" y2="10"></line>
                      </svg>
                      <div class="text-sm text-gray-900">Payment Methods</div>
                    </div>
                    <div v-if="paymentMethods.length > 0" class="flex flex-wrap gap-2 pl-6">
                      <span v-for="method in paymentMethods" :key="method" class="bg-gray-100 text-gray-700 px-2 py-1 rounded text-xs">{{ method }}</span>
                    </div>
                    <p v-else class="text-sm text-gray-600 pl-6">Not specified</p>
                  </div>
                </div>
              </div>

              <!-- Free-text "Why Choose" bullets panel removed Sep 22 —
                   Colin PMAP: the USP picker above serves the same
                   purpose, and 0/41 vendors ever populated the free-text
                   field. Every vendor was seeing the generic default
                   ("Third-party lab tested" etc) as if it were their
                   own claim. If a vendor's story genuinely needs prose,
                   the Manufacturing / Independent Testing sections
                   further down are the right home. -->


              <!-- Manufacturing — Colin PMAP #7a. Free-text section for
                   vendors to describe where + how their peptides are
                   produced. Distinct from the verified cGMP badge (which
                   is gated by document review). Only renders when the
                   vendor has filled it in, unless the owner is editing. -->
              <div
                v-if="brand.is_owner || brand.manufacturing_notes"
                class="bg-white border border-gray-200 rounded-lg p-6"
              >
                <div class="flex items-center gap-2 mb-3">
                  <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 text-emerald-600" aria-hidden="true">
                    <path d="M2 20a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8l-7 5V8l-7 5V4a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2z"/>
                  </svg>
                  <h3 class="text-base font-semibold text-gray-900">Manufacturing</h3>
                </div>
                <InlineEditField
                  v-if="brand.is_owner"
                  :model-value="brand.manufacturing_notes"
                  field="manufacturing_notes"
                  label="manufacturing notes"
                  placeholder="Where and how your peptides are made — facility, precursors, quality controls."
                  :owner="true"
                  :brand-slug="brand.slug"
                  :multiline="true"
                  :rows="5"
                  @update:model-value="brand.manufacturing_notes = $event"
                >
                  <template #default="{ value }">
                    <p class="text-sm text-gray-700 whitespace-pre-line break-words">{{ value || 'Describe your manufacturing setup so buyers know what they\'re getting.' }}</p>
                  </template>
                </InlineEditField>
                <p v-else class="text-sm text-gray-700 whitespace-pre-line break-words">{{ brand.manufacturing_notes }}</p>
              </div>

              <!-- Independent Testing — Colin PMAP #7a. Free-text section
                   for the labs a vendor uses + where COAs live. Separate
                   from the verified 7+ Tested badge (document-gated). -->
              <div
                v-if="brand.is_owner || brand.independent_testing_notes"
                class="bg-white border border-gray-200 rounded-lg p-6"
              >
                <div class="flex items-center gap-2 mb-3">
                  <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 text-emerald-600" aria-hidden="true">
                    <path d="M10 2v7.31"/><path d="M14 9.3V2"/><path d="M8.5 2h7"/><path d="M14 9.3a6.5 6.5 0 1 1-4 0"/>
                  </svg>
                  <h3 class="text-base font-semibold text-gray-900">Independent Testing</h3>
                </div>
                <InlineEditField
                  v-if="brand.is_owner"
                  :model-value="brand.independent_testing_notes"
                  field="independent_testing_notes"
                  label="independent testing notes"
                  placeholder="Which labs test each batch + where results are published."
                  :owner="true"
                  :brand-slug="brand.slug"
                  :multiline="true"
                  :rows="5"
                  @update:model-value="brand.independent_testing_notes = $event"
                >
                  <template #default="{ value }">
                    <p class="text-sm text-gray-700 whitespace-pre-line break-words">{{ value || 'Describe your testing protocol so buyers know what independent labs verify each batch.' }}</p>
                  </template>
                </InlineEditField>
                <p v-else class="text-sm text-gray-700 whitespace-pre-line break-words">{{ brand.independent_testing_notes }}</p>
              </div>
            </div>
          </aside>
        </div>
      </div>

    <!-- Success/Error Messages -->
    <div
      v-if="reviewMessage"
      :class="[
        'fixed top-4 right-4 z-50 px-6 py-4 rounded-lg shadow-lg max-w-md',
        reviewMessageType === 'success' 
          ? 'bg-green-50 border border-green-200 text-green-800' 
          : 'bg-red-50 border border-red-200 text-red-800'
      ]"
    >
      <div class="flex items-start gap-3">
        <svg
          v-if="reviewMessageType === 'success'"
          class="w-5 h-5 text-green-600 flex-shrink-0 mt-0.5"
          fill="none"
          stroke="currentColor"
          viewBox="0 0 24 24"
        >
          <path
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke-width="2"
            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"
          />
        </svg>
        <svg
          v-else
          class="w-5 h-5 text-red-600 flex-shrink-0 mt-0.5"
          fill="none"
          stroke="currentColor"
          viewBox="0 0 24 24"
        >
          <path
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke-width="2"
            d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"
          />
        </svg>
        <div class="flex-1">
          <p class="font-roboto font-medium text-sm leading-relaxed">
            {{ reviewMessage }}
          </p>
        </div>
        <button
          @click="reviewMessage = null"
          class="flex-shrink-0 text-gray-400 hover:text-gray-600 transition-colors"
        >
          <svg
            class="w-5 h-5"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
          >
            <path
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="2"
              d="M6 18L18 6M6 6l12 12"
            />
          </svg>
        </button>
      </div>
    </div>

    <!-- Filter Sidebar Modal Overlay -->
    <div 
      v-if="showSidebar"
      class="fixed inset-0 z-50 flex"
      @click="showSidebar = false"
    >
      <!-- Backdrop -->
      <div class="absolute inset-0 bg-black/50"></div>
      
      <!-- Sidebar -->
      <div class="w-full sm:w-96 bg-white shadow-xl overflow-y-auto ml-auto relative z-10" @click.stop>
        <div class="p-6 border-b border-gray-200">
          <div class="flex items-center justify-between">
            <h3 class="font-hv-muse font-normal text-2xl leading-normal tracking-normal text-teal-700 m-0">Filter Products</h3>
            <button 
              @click="showSidebar = false"
              class="text-gray-500 hover:text-gray-700"
            >
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>
        </div>
        <div class="p-6 space-y-4">
          <!-- Use Filter -->
          <div>
            <button 
              @click="expandedFilters.use = !expandedFilters.use"
              class="w-full flex items-center justify-between py-2 font-roboto font-medium text-base leading-normal tracking-normal text-gray-800"
            >
              <span>Use</span>
              <svg class="w-5 h-5" :class="expandedFilters.use ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
              </svg>
            </button>
            <div v-if="expandedFilters.use" class="mt-2 space-y-2">
              <label 
                v-for="use in filterOptions.uses"
                :key="use.id"
                class="flex items-center gap-2 cursor-pointer"
              >
                <input 
                  type="radio"
                  :value="use.id"
                  v-model="selectedFilters.use"
                  @change="applyFilters"
                  class="rounded border-gray-300"
                  name="use-filter"
                />
                <span class="font-roboto font-normal text-sm leading-normal tracking-normal text-gray-700">{{ use.name }}</span>
              </label>
            </div>
          </div>

          <!-- Type Filter -->
          <div>
            <button 
              @click="expandedFilters.type = !expandedFilters.type"
              class="w-full flex items-center justify-between py-2 font-roboto font-medium text-base leading-normal tracking-normal text-gray-800"
            >
              <span>Type</span>
              <svg class="w-5 h-5" :class="expandedFilters.type ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
              </svg>
            </button>
            <div v-if="expandedFilters.type" class="mt-2 space-y-2">
              <label 
                v-for="type in filterOptions.types"
                :key="type.id"
                class="flex items-center gap-2 cursor-pointer"
              >
                <input 
                  type="radio"
                  :value="type.id"
                  v-model="selectedFilters.type"
                  @change="applyFilters"
                  class="rounded border-gray-300"
                  name="type-filter"
                />
                <span class="font-roboto font-normal text-sm leading-normal tracking-normal text-gray-700">{{ type.name }}</span>
              </label>
            </div>
          </div>

          <!-- Cost Filter -->
          <div>
            <button 
              @click="expandedFilters.cost = !expandedFilters.cost"
              class="w-full flex items-center justify-between py-2 font-roboto font-medium text-base leading-normal tracking-normal text-gray-800"
            >
              <span>Cost</span>
              <svg class="w-5 h-5" :class="expandedFilters.cost ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
              </svg>
            </button>
            <div v-if="expandedFilters.cost" class="mt-2 space-y-2">
              <div class="flex items-center gap-2">
                <input 
                  type="number"
                  v-model.number="selectedFilters.cost_min"
                  @change="applyFilters"
                  placeholder="Min"
                  class="w-full px-3 py-2 border border-gray-300 rounded-[500px] font-roboto font-normal text-sm leading-normal tracking-normal text-gray-800"
                />
                <span class="font-roboto font-normal text-sm leading-normal tracking-normal text-gray-600">to</span>
                <input 
                  type="number"
                  v-model.number="selectedFilters.cost_max"
                  @change="applyFilters"
                  placeholder="Max"
                  class="w-full px-3 py-2 border border-gray-300 rounded-[500px] font-roboto font-normal text-sm leading-normal tracking-normal text-gray-800"
                />
              </div>
            </div>
          </div>

          <!-- Location Filter -->
          <div>
            <button 
              @click="expandedFilters.location = !expandedFilters.location"
              class="w-full flex items-center justify-between py-2 font-roboto font-medium text-base leading-normal tracking-normal text-gray-800"
            >
              <span>Location</span>
              <svg class="w-5 h-5" :class="expandedFilters.location ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
              </svg>
            </button>
            <div v-if="expandedFilters.location" class="mt-2 space-y-2">
              <label 
                v-for="location in filterOptions.locations"
                :key="location.id"
                class="flex items-center gap-2 cursor-pointer"
              >
                <input 
                  type="radio"
                  :value="location.id"
                  v-model="selectedFilters.location"
                  @change="applyFilters"
                  class="rounded border-gray-300"
                  name="location-filter"
                />
                <span class="font-roboto font-normal text-sm leading-normal tracking-normal text-gray-700">{{ location.name }}</span>
              </label>
            </div>
          </div>

        </div>
        <div class="p-6 border-t border-gray-200 flex gap-4">
          <button 
            @click="clearFilters"
            class="flex-1 py-2 px-4 rounded-[500px] bg-gray-200 font-roboto font-medium text-sm leading-none tracking-normal text-gray-800 hover:bg-gray-300 flex items-center justify-center gap-2"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
            Clear Filters
          </button>
          <button 
            @click="applyFilters"
            class="flex-1 py-2 px-4 rounded-[500px] bg-teal-700 font-roboto font-medium text-sm leading-none tracking-normal text-white hover:bg-teal-800 flex items-center justify-center gap-2"
          >
            Show ({{ products.total }})
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
            </svg>
          </button>
        </div>
      </div>
    </div>
    </div>
  </ModernLayout>
</template>

<script setup>
import { ref, computed, onMounted, nextTick, h, defineComponent, watchEffect } from 'vue'
import { Link, router, useForm, usePage } from '@inertiajs/vue3'
import ModernLayout from '@/Pages/Layouts/ModernLayout.vue'
import LocationFilterChip from '@/components/ui/LocationFilterChip.vue'
import VendorLogo from '@/components/ui/VendorLogo.vue'
import { stripSiteSuffix } from '@/utils/pageTitle'
import InlineEditField from '@/components/InlineEditField.vue'
import { USP_OPTIONS } from '@/data/uspOptions'
import { humanize as humanizeHours, daysList as hoursDaysList, openStatus } from '@/composables/useBusinessHours'
import MainButton from '@/components/MainButton.vue'
import ProductSimpleCard from '@/components/ProductSimpleCard.vue'
import RatingDisplay from '@/components/RatingDisplay.vue'
import VendorGrading from '@/components/VendorGrading.vue'
import Pagination from '@/components/Pagination.vue'
import { trackClick, trackImpression } from '@/lib/bannerTracking'

function trackVisitWebsite() {
  if (!props.brand?.id) return
  trackClick({
    slot: 'brand_storefront_visit',
    banner_key: props.brand.slug || String(props.brand.id),
    brand_id: props.brand.id,
    destination_url: props.brand.affiliate_visit_url || props.brand.shop_url || null,
  })
}
function trackCouponCopy() {
  if (!props.brand?.id) return
  trackClick({
    slot: 'brand_storefront_coupon',
    banner_key: props.brand.slug || String(props.brand.id),
    brand_id: props.brand.id,
    meta: { code: props.brand.discount_code || null },
  })
}
onMounted(() => {
  if (props.brand?.id) {
    trackImpression({
      slot: 'brand_storefront',
      banner_key: props.brand.slug || String(props.brand.id),
      brand_id: props.brand.id,
    })
  }
})

const props = defineProps({
  brand: Object,
  products: Object,
  filterOptions: Object,
  priceRange: Object,
  filters: Object,
  sort: String,
  sortDir: String,
  search: String,
  reviews: {
    type: Array,
    default: () => []
  },
  externalReviews: {
    type: Array,
    default: () => []
  },
  // Vendor page sections built on the server (vendor page spec, Dec 7
  // 2026). A section with no data is null and does not render.
  vendorPage: {
    type: Object,
    default: () => ({})
  },
  seo: {
    type: Object,
    default: () => ({
      title: null,
      description: null,
      og_title: null,
      og_description: null,
      og_image: null,
      image: null,
      url: null,
      canonical: null,
    })
  }
})

// Mobile trust row under the vendor header. Lab names match the ones
// /testing-labs groups by; they come from the vendor's own copy, so the
// chip is worded as the vendor's statement, not ours.
const TESTING_LABS = ['Janoshik', 'KryoLabs', 'Simec', 'Certara', 'BioTech Analytical']
const mobileTrustChips = computed(() => {
  const b = props.brand || {}
  const chips = []

  const ships = Array.isArray(b.ships_to) ? b.ships_to.filter(Boolean) : []
  if (ships.length) {
    const extra = ships.length > 2 ? ` +${ships.length - 2}` : ''
    chips.push({ key: 'ships', label: `Ships to ${ships.slice(0, 2).join(', ')}${extra}`, title: ships.join(', ') })
  } else if (b.location) {
    chips.push({ key: 'ships', label: `Based in ${b.location}` })
  }

  const text = `${b.description || ''} ${b.independent_testing_notes || ''}`.toLowerCase()
  const lab = TESTING_LABS.find((name) => text.includes(name.toLowerCase()))
  if (lab) {
    chips.push({ key: 'lab', label: `Tests with ${lab}`, title: 'Third-party lab named by the vendor' })
  }

  // The coupon percent lives on each product row (brand_discount_percent).
  const row = (props.products?.data || []).find((p) => Number(p.brand_discount_percent) > 0)
  if (row) {
    const pct = Number(Number(row.brand_discount_percent).toFixed(1))
    const code = row.brand_coupon_code || b.discount_code || 'PMAP'
    chips.push({ key: 'coupon', tone: 'deal', label: `${pct}% off with ${code}` })
  }

  return chips
})

const ArrowRightIcon = defineComponent({
  name: 'ArrowRightIcon',
  setup() {
    return () =>
      h(
        'svg',
        {
          width: 20,
          height: 16,
          viewBox: '0 0 20 16',
          fill: 'none',
          xmlns: 'http://www.w3.org/2000/svg',
          class: 'w-5 h-4',
        },
        [
          h('path', {
            d: 'M12 1L19 8M19 8L12 15M19 8L1 8',
            stroke: 'currentColor',
            'stroke-width': 2,
            'stroke-linecap': 'round',
            'stroke-linejoin': 'round',
          }),
        ],
      )
  },
})

const page = usePage()

// Customer auth (shared via Inertia middleware)
const authUser = computed(() => page.props.auth?.user ?? null)
const isCustomer = computed(() => authUser.value?.role === 'customer')

// Sign-in / register CTAs round-trip back to the reviews section after auth.
const reviewsRedirectUrl = computed(() => {
  if (typeof window === 'undefined') return `/brand/${props.brand?.slug}#reviews`
  return `${window.location.pathname}${window.location.search}#reviews`
})
const signInHref = computed(() => `/login?redirect=${encodeURIComponent(reviewsRedirectUrl.value)}`)
const registerHref = computed(() => `/register?redirect=${encodeURIComponent(reviewsRedirectUrl.value)}`)

// Computed values for reactive SEO updates (automatically from vendor data)
const title = computed(() => {
  if (props.seo?.title) {
    return stripSiteSuffix(props.seo.title, page.props.site_name)
  }
  return `${props.brand?.name || 'Vendor'}: Coupon Codes & Reviews`
})

const description = computed(() => {
  // Use SEO description if provided, otherwise generate from vendor description
  if (props.seo?.description) {
    return props.seo.description
  }
  if (props.brand?.description) {
    // Truncate to ~155 chars
    const desc = props.brand.description.replace(/\s+/g, ' ').trim()
    return desc.length > 155 ? desc.substring(0, 155) + '...' : desc
  }
  return 'Browse products from ' + (props.brand?.name || 'this vendor') + '. Compare listed prices across vendors. Catalog data only: RUO.'
})

const url = computed(() => {
  return props.seo?.url || page.url
})

const ogTitle = computed(() => {
  return props.seo?.og_title || title.value
})

const ogDescription = computed(() => {
  return props.seo?.og_description || description.value
})

const ogImage = computed(() => {
  // Use SEO og_image if provided, otherwise use brand logo
  return props.seo?.og_image || props.seo?.image || props.brand?.logo || null
})

const canonical = computed(() => {
  return props.seo?.canonical || url.value
})

// Watch for SEO changes and update document title and meta tags immediately
watchEffect(() => {
  // Update document title
  document.title = title.value
  
  // Update meta description
  let metaDescription = document.querySelector('meta[name="description"]')
  if (!metaDescription) {
    metaDescription = document.createElement('meta')
    metaDescription.setAttribute('name', 'description')
    document.head.appendChild(metaDescription)
  }
  metaDescription.setAttribute('content', description.value)
  
  // Update canonical link
  let canonicalLink = document.querySelector('link[rel="canonical"]')
  if (!canonicalLink) {
    canonicalLink = document.createElement('link')
    canonicalLink.setAttribute('rel', 'canonical')
    document.head.appendChild(canonicalLink)
  }
  canonicalLink.setAttribute('href', canonical.value)
  
  // Update Open Graph tags
  const updateMetaTag = (property, content) => {
    if (!content) return // Don't set empty values
    let meta = document.querySelector(`meta[property="${property}"]`)
    if (!meta) {
      meta = document.createElement('meta')
      meta.setAttribute('property', property)
      document.head.appendChild(meta)
    }
    meta.setAttribute('content', content)
  }
  
  updateMetaTag('og:title', ogTitle.value)
  updateMetaTag('og:description', ogDescription.value)
  updateMetaTag('og:url', url.value)
  if (ogImage.value) {
    updateMetaTag('og:image', ogImage.value)
  }
})

// Hero background lazy loading
const heroBgRef = ref(null)
const heroBgLoaded = ref(false)

// Sort dropdown
const showSortDropdown = ref(false)
// Filter sidebar
const showSidebar = ref(false)
// Initialize searchQuery from URL parameters or props
const searchQuery = ref(props.search || '')
// Canonical listing URL. /product/{slug}/{id} 301s here, so linking
// it directly saves a redirect hop on every card click.
function productHref(product) {
  const vendor = product.brand?.slug || props.brand?.slug
  return vendor
    ? `/product/${vendor}/${product.slug}/${product.id}`
    : `/product/${product.slug}/${product.id}`
}

const perPage = ref(props.products.per_page || 20)
const currentSort = ref(props.sort || 'featured')
const currentSortDir = ref(props.sortDir || 'desc')

const sortOptions = [
  { key: 'featured', label: 'Featured', sort: 'featured', dir: 'desc' },
  { key: 'price-asc', label: 'Price: Low', sort: 'price', dir: 'asc' },
  { key: 'price-desc', label: 'Price: High', sort: 'price', dir: 'desc' },
  { key: 'rating', label: 'Top Rated', sort: 'rating', dir: 'desc' },
  { key: 'reviews', label: 'Most Reviews', sort: 'reviews', dir: 'desc' },
  { key: 'name', label: 'A-Z', sort: 'name', dir: 'asc' },
]

// Vendor page sections, built on the server. Every rating in them has
// passed the server's one rating check (RatingSources); the page works out
// none of its own.
const vp = computed(() => props.vendorPage || {})
const trust = computed(() => vp.value.trust || { facts: [], sources: [], checked: null })
const priceTable = computed(() => (vp.value.price_table?.rows?.length ? vp.value.price_table : null))
const similar = computed(() => (vp.value.similar?.rows?.length ? vp.value.similar : null))
const reputation = computed(() => (vp.value.reputation?.cards?.length ? vp.value.reputation : null))
const ownRating = computed(() => vp.value.own_rating || null)
const company = computed(() => vp.value.company || null)
const showAllPrices = ref(false)

// "99.64% · batch GL-010178 · 30 Jun 2026", or "Lab report" when the
// vendor gave none of those.
function coaLabel(coa) {
  const parts = [coa?.purity, coa?.batch ? `batch ${coa.batch}` : null, coa?.tested_label].filter(Boolean)
  return parts.length ? parts.join(' · ') : 'Lab report'
}

// Structured USPs — resolve preset keys to icon+label.
const USP_MAP = Object.fromEntries(USP_OPTIONS.map(o => [o.key, o]))
const whyChooseBullets = computed(() =>
  (Array.isArray(props.brand?.why_choose_bullets) ? props.brand.why_choose_bullets : [])
    .map(b => String(b || '').trim())
    .filter(Boolean)
)

const uspBadges = computed(() => {
  const keys = props.brand?.usps
  if (!Array.isArray(keys)) return []
  return keys.map(k => USP_MAP[k]).filter(Boolean)
})

// Per-day list, plus a fallback humanized string, plus live Open/Closed pill.
const hoursDays = computed(() => hoursDaysList(props.brand?.business_hours_json))
const hoursHuman = computed(() => humanizeHours(props.brand?.business_hours_json))
const openPill = computed(() => openStatus(props.brand?.business_hours_json))
const hoursTz = computed(() => hoursDays.value[0]?.tz || '')

const EXTERNAL_SOURCE_META = {
  trustpilot:   { label: 'Trustpilot' },
  reviews_io:   { label: 'Reviews.io' },
  google:       { label: 'Google Reviews' },
  // pepreviewpro entry removed Sep 30 (Colin).
}
// Flat, sorted merge of every imported review — no per-source grouping,
// no outbound links (Colin Sep 1: keep users on our site).
function reviewSourceLabel(source) {
  return EXTERNAL_SOURCE_META[source]?.label || ''
}

const externalReviewsFlat = computed(() => {
  const rows = Array.isArray(props.externalReviews) ? [...props.externalReviews] : []
  return rows.sort((a, b) => (String(b.published_at || '')).localeCompare(String(a.published_at || '')))
})
const hasReviews = computed(() => (props.reviews?.length || 0) > 0 || externalReviewsFlat.value.length > 0)

// Who is offered a way to leave a review: signed-out visitors, anyone who
// still has to verify their email, and signed-in customers.
const canLeaveReview = computed(() => !authUser.value || !authUser.value.email_verified_at || isCustomer.value)

// Star histogram of Peptidemap's own reviews, under their overall rating.
const ownStarBreakdown = computed(() => {
  const buckets = { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 }
  for (const r of props.reviews || []) {
    const b = Math.round(Number(r.rating) || 0)
    if (b >= 1 && b <= 5) buckets[b]++
  }
  return buckets
})

// Percentage per star, rounded to an integer.
function starPercent(n) {
  const total = Object.values(ownStarBreakdown.value).reduce((a, b) => a + b, 0)
  if (!total) return 0
  return Math.round((ownStarBreakdown.value[n] / total) * 100)
}

// Certifications — vendor-declared only. Backend passes brand.certifications
// as an array of strings; empty/null hides the whole panel. Never populate
// with defaults (the previous hardcoded ISO/FDA list surfaced credentials
// vendors don't actually hold — flagged by IDUN in Aug 2026).
const certifications = computed(() => {
  const raw = props.brand?.certifications
  if (Array.isArray(raw)) return raw.filter(Boolean)
  if (typeof raw === 'string' && raw.trim()) {
    try {
      const parsed = JSON.parse(raw)
      return Array.isArray(parsed) ? parsed.filter(Boolean) : []
    } catch {
      return []
    }
  }
  return []
})

// Payment Methods - use from database, fallback to empty array
const paymentMethods = computed(() => {
  return props.brand?.payment_methods || []
})

// Sort icon component
const sortIcon = computed(() => {
  if (props.sortDir === 'asc') {
    return h('svg', {
      width: '20',
      height: '18',
      viewBox: '0 0 20 18',
      fill: 'none',
      xmlns: 'http://www.w3.org/2000/svg'
    }, [
      h('path', {
        d: 'M1 1H14M1 5H10M1 9H10M15 5V17M15 17L11 13M15 17L19 13',
        stroke: '#1F2937',
        'stroke-width': '2',
        'stroke-linecap': 'round',
        'stroke-linejoin': 'round'
      })
    ])
  } else {
    return h('svg', {
      width: '20',
      height: '18',
      viewBox: '0 0 20 18',
      fill: 'none',
      xmlns: 'http://www.w3.org/2000/svg'
    }, [
      h('g', {
        transform: 'translate(0,18) scale(1,-1)'
      }, [
        h('path', {
          d: 'M1 1H14M1 5H10M1 9H10M15 5V17M15 17L11 13M15 17L19 13',
          stroke: '#1F2937',
          'stroke-width': '2',
          'stroke-linecap': 'round',
          'stroke-linejoin': 'round'
        })
      ])
    ])
  }
})

// Expanded filters
const expandedFilters = ref({
  use: false,
  type: false,
  cost: false,
  location: props.filters?.location ? true : false,
})

// Selected filters (no brand filter since we're already filtering by brand)
const selectedFilters = ref({
  use: props.filters?.use ? parseInt(props.filters.use) : null,
  type: props.filters?.type ? parseInt(props.filters.type) : null,
  location: props.filters?.location ? parseInt(props.filters.location) : null,
  cost_min: props.filters?.cost_min || '',
  cost_max: props.filters?.cost_max || '',
})

// Quick filters (no brand filter)
const quickFilters = [
  { key: 'use', label: 'Use' },
  { key: 'type', label: 'Type' },
  { key: 'cost', label: 'Cost' },
  { key: 'location', label: 'Location' },
]

// Active filters for quick filter buttons
const activeFilters = computed(() => {
  return {
    use: selectedFilters.value.use !== null,
    type: selectedFilters.value.type !== null,
    cost: selectedFilters.value.cost_min || selectedFilters.value.cost_max,
    location: selectedFilters.value.location !== null,
  }
})

const getFilterCount = (key) => {
  if (key === 'use') return selectedFilters.value.use !== null ? 1 : 0
  if (key === 'type') return selectedFilters.value.type !== null ? 1 : 0
  if (key === 'location') return selectedFilters.value.location !== null ? 1 : 0
  if (key === 'cost') return (selectedFilters.value.cost_min || selectedFilters.value.cost_max) ? 1 : 0
  return 0
}

const toggleQuickFilter = (key) => {
  showSidebar.value = true
  if (key === 'use' || key === 'type' || key === 'location' || key === 'cost') {
    expandedFilters.value[key] = true
  }
}

const applyFilters = () => {
  const params = new URLSearchParams()
  
  // Preserve search query
  if (searchQuery.value) {
    params.set('search', searchQuery.value)
  }
  
  if (selectedFilters.value.use !== null) {
    params.set('use', selectedFilters.value.use)
  }
  if (selectedFilters.value.type !== null) {
    params.set('type', selectedFilters.value.type)
  }
  if (selectedFilters.value.location !== null) {
    params.set('location', selectedFilters.value.location)
  }
  if (selectedFilters.value.cost_min) {
    params.set('cost_min', selectedFilters.value.cost_min)
  }
  if (selectedFilters.value.cost_max) {
    params.set('cost_max', selectedFilters.value.cost_max)
  }
  if (props.sort) {
    params.set('sort', props.sort)
  }
  if (props.sortDir) {
    params.set('sort_dir', props.sortDir)
  }
  if (perPage.value) {
    params.set('per_page', perPage.value)
  }

  router.visit(`/brand/${props.brand.slug}?${params.toString()}`, {
    preserveState: true,
    preserveScroll: true,
  })
}

const clearFilters = () => {
  selectedFilters.value = {
    use: null,
    type: null,
    location: null,
    cost_min: '',
    cost_max: '',
  }
  applyFilters()
}

const applySort = (sort, dir) => {
  currentSort.value = sort
  currentSortDir.value = dir
  const params = new URLSearchParams(window.location.search)
  
  // Preserve search query
  if (searchQuery.value) {
    params.set('search', searchQuery.value)
  }
  
  // Preserve filters
  if (selectedFilters.value.use !== null) {
    params.set('use', selectedFilters.value.use)
  }
  if (selectedFilters.value.type !== null) {
    params.set('type', selectedFilters.value.type)
  }
  if (selectedFilters.value.location !== null) {
    params.set('location', selectedFilters.value.location)
  }
  if (selectedFilters.value.cost_min) {
    params.set('cost_min', selectedFilters.value.cost_min)
  }
  if (selectedFilters.value.cost_max) {
    params.set('cost_max', selectedFilters.value.cost_max)
  }
  
  params.set('sort', sort)
  params.set('sort_dir', dir)
  if (perPage.value) {
    params.set('per_page', perPage.value)
  }
  
  router.visit(`/brand/${props.brand.slug}?${params.toString()}`, {
    preserveState: true,
    preserveScroll: true,
  })
}

let searchTimeout = null

const handleSearchInput = () => {
  // Debounce search to avoid too many requests
  clearTimeout(searchTimeout)
  searchTimeout = setTimeout(() => {
    applySearch()
  }, 500) // Wait 500ms after user stops typing
}

const applySearch = () => {
  const params = new URLSearchParams(window.location.search)
  
  // Update search parameter
  if (searchQuery.value) {
    params.set('search', searchQuery.value)
  } else {
    params.delete('search')
  }
  
  // Reset to first page when searching
  params.set('page', '1')
  
  // Preserve other filters
  if (selectedFilters.value.use !== null) {
    params.set('use', selectedFilters.value.use)
  }
  if (selectedFilters.value.type !== null) {
    params.set('type', selectedFilters.value.type)
  }
  if (selectedFilters.value.location !== null) {
    params.set('location', selectedFilters.value.location)
  }
  if (selectedFilters.value.cost_min) {
    params.set('cost_min', selectedFilters.value.cost_min)
  }
  if (selectedFilters.value.cost_max) {
    params.set('cost_max', selectedFilters.value.cost_max)
  }
  if (props.sort) {
    params.set('sort', props.sort)
  }
  if (props.sortDir) {
    params.set('sort_dir', props.sortDir)
  }
  if (perPage.value) {
    params.set('per_page', perPage.value)
  }
  
  router.visit(`/brand/${props.brand.slug}?${params.toString()}`, {
    preserveState: true,
    preserveScroll: true,
  })
}

const getPageUrl = (page) => {
  const params = new URLSearchParams(window.location.search)
  params.set('page', page)
  return `/brand/${props.brand.slug}?${params.toString()}`
}

const handlePerPageChange = (perPage) => {
  const params = new URLSearchParams(window.location.search)
  params.set('per_page', perPage)
  params.set('page', 1) // Reset to first page when changing per page
  router.visit(`/brand/${props.brand.slug}?${params.toString()}`, {
    preserveState: true,
    preserveScroll: false,
  })
}

const handleCtaClick = (url) => {
  router.visit(url)
}

function truncateDesc(text) {
  if (!text || text.length <= 300) return text
  const cut = text.substring(0, 300)
  const lastSpace = cut.lastIndexOf(' ')
  return (lastSpace > 200 ? cut.substring(0, lastSpace) : cut) + '...'
}

const copyDiscountCode = async () => {
  trackCouponCopy()
  const code = props.brand?.discount_code || 'PMAP'
  
  // Try modern Clipboard API first (requires secure context)
  if (navigator.clipboard && navigator.clipboard.writeText) {
    try {
      await navigator.clipboard.writeText(code)
      alert('Discount code copied to clipboard!')
      return
    } catch (err) {
      console.warn('Clipboard API failed, trying fallback:', err)
    }
  }
  
  // Fallback method for non-secure contexts or older browsers
  try {
    // Create a temporary textarea element
    const textarea = document.createElement('textarea')
    textarea.value = code
    textarea.style.position = 'fixed'
    textarea.style.left = '-999999px'
    textarea.style.top = '-999999px'
    document.body.appendChild(textarea)
    textarea.focus()
    textarea.select()
    
    // Try to copy using execCommand (deprecated but widely supported)
    const successful = document.execCommand('copy')
    document.body.removeChild(textarea)
    
    if (successful) {
      alert('Discount code copied to clipboard!')
    } else {
      // Last resort: show the code and ask user to copy manually
      prompt('Please copy this discount code:', code)
    }
  } catch (err) {
    console.error('Fallback copy method failed:', err)
    // Last resort: show the code and ask user to copy manually
    prompt('Please copy this discount code:', code)
  }
}

// const page = usePage()

// Review submission state
const isSubmittingReview = ref(false)
const reviewMessage = ref(null)
const reviewMessageType = ref('success') // 'success' or 'error'
const showLeaveFeedback = ref(false)

const handleGradingSubmit = (gradingData) => {
  isSubmittingReview.value = true
  reviewMessage.value = null

  const form = useForm({
    shipping_time: gradingData.shipping_time,
    customer_service: gradingData.customer_service,
    quality: gradingData.quality,
    cost: gradingData.cost,
    packaging: gradingData.packaging,
    user_name: gradingData.user_name,
    user_email: gradingData.user_email,
    review: gradingData.review || null,
    _token: page.props.csrf_token,
  })

  form.post(`/brands/${props.brand.id}/reviews`, {
    preserveScroll: true,
    onSuccess: () => {
      isSubmittingReview.value = false
      reviewMessageType.value = 'success'
      reviewMessage.value = 'Thank you for your review! Your rating has been submitted successfully.'
      
      // Auto-hide success message after 5 seconds
      setTimeout(() => {
        reviewMessage.value = null
      }, 5000)

      // Refresh the page to show updated ratings
      router.reload({ only: ['brand'] })
    },
    onError: (errors) => {
      isSubmittingReview.value = false
      reviewMessageType.value = 'error'
      
      // Helper function to get error message (handles both array and string formats)
      const getErrorMessage = (error) => {
        if (Array.isArray(error)) {
          return error[0]
        }
        if (typeof error === 'string') {
          return error
        }
        return null
      }
      
      // Build error message from validation errors
      let errorText = 'Failed to submit review. '
      
      if (errors.user_name) {
        errorText = getErrorMessage(errors.user_name) || 'Please enter your name.'
      } else if (errors.user_email) {
        errorText = getErrorMessage(errors.user_email) || 'Please enter a valid email address.'
      } else if (errors.shipping_time || errors.customer_service || errors.quality || errors.cost || errors.packaging) {
        errorText = 'Please rate all categories before submitting.'
      } else if (errors.message) {
        errorText = getErrorMessage(errors.message) || errors.message
      } else if (errors.rating) {
        errorText = getErrorMessage(errors.rating) || 'Please provide a rating.'
      } else {
        // Check for any other error fields
        const firstError = Object.values(errors)[0]
        if (firstError) {
          errorText = getErrorMessage(firstError) || 'Please check your information and try again.'
        } else {
          errorText = 'Please check your information and try again.'
        }
      }
      
      reviewMessage.value = errorText
      
      // Auto-hide error message after 7 seconds
      setTimeout(() => {
        reviewMessage.value = null
      }, 7000)
    }
  })
}


// Debug: Log reviews data to check structure
// onMounted(() => {
//   if (props.reviews && props.reviews.length > 0) {
//     console.log('Reviews data:', props.reviews)
//     console.log('First review:', props.reviews[0])
//     console.log('First review.review field:', props.reviews[0]?.review)
//   }
// })

// Setup lazy loading for hero background
onMounted(() => {
  nextTick(() => {
    if (heroBgRef.value) {
      const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
          if (entry.isIntersecting) {
            const bgImage = entry.target.getAttribute('data-bg-image')
            if (bgImage) {
              const img = new Image()
              img.onload = () => {
                heroBgLoaded.value = true
              }
              img.src = bgImage
            }
            observer.unobserve(entry.target)
          }
        })
      }, {
        rootMargin: '50px'
      })
      observer.observe(heroBgRef.value)
    }
  })
})

// Close dropdowns when clicking outside
onMounted(() => {
  document.addEventListener('click', (e) => {
    if (!e.target.closest('.relative')) {
      showSortDropdown.value = false
    }
  })
})
</script>

<style>
/* Global (not scoped) so the keyframes name + selector survive Vue's
   data-attribute rewriting. Periodic wiggle on the PMAP coupon button
   to draw the eye — every ~4s, lasts ~800ms. More noticeable than the
   first pass: 5deg rotation + a subtle scale punch. */
.pmap-coupon-shake {
  animation: pmap-coupon-shake 4s ease-in-out infinite;
  transform-origin: center center;
  will-change: transform;
}
.pmap-coupon-shake:hover {
  animation-play-state: paused;
}
@keyframes pmap-coupon-shake {
  0%, 80%, 100% { transform: rotate(0deg) scale(1); }
  82% { transform: rotate(-5deg) scale(1.04); }
  85% { transform: rotate(5deg) scale(1.04); }
  88% { transform: rotate(-4deg) scale(1.03); }
  91% { transform: rotate(4deg) scale(1.02); }
  94% { transform: rotate(-2deg) scale(1.01); }
  97% { transform: rotate(0deg) scale(1); }
}
@media (prefers-reduced-motion: reduce) {
  .pmap-coupon-shake {
    animation: none;
  }
}

/* Trust line under the H1. Every part draws a bar before itself; the row
   sits 1.25rem to the left inside a box that clips sideways, so the bar of
   a part that starts a line (the first part, or one a phone wraps) is out
   of view. Only this box clips, never the page. */
.vendor-trust {
  overflow: hidden;
}
@supports (overflow-x: clip) {
  .vendor-trust {
    overflow: visible;
    overflow-x: clip;
  }
}
.vendor-trust > div {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  row-gap: 0.125rem;
  margin-left: -1.25rem;
}
.vendor-trust-part {
  position: relative;
  min-width: 0;
  padding-left: 1.25rem;
}
.vendor-trust-part::before {
  content: "|";
  position: absolute;
  left: 0.5rem;
  color: var(--color-hairline);
}

/* Agency copy on the vendor page (Brand SEO intro and page copy). The
   server allows only the "chips" and "chip-warn" classes in it. */
.vendor-copy {
  overflow-wrap: break-word;
}
.vendor-copy ul:not(.chips) {
  list-style: disc;
}
.vendor-copy ol {
  list-style: decimal;
}
.vendor-copy ul.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.375rem;
  margin: 0.75rem 0;
  padding-left: 0;
  list-style: none;
}
.vendor-copy ul.chips li {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  margin: 0;
  padding: 0.125rem 0.625rem;
  border: 1px solid #a7f3d0;
  border-radius: 9999px;
  background: #ecfdf5;
  color: #065f46;
  font-size: 12px;
  font-weight: 500;
  line-height: 1.5;
}
.vendor-copy ul.chips li::before {
  content: "\2713";
  font-weight: 700;
}
.vendor-copy ul.chips li.chip-warn {
  border-color: #fde68a;
  background: #fffbeb;
  color: #92400e;
}
.vendor-copy ul.chips li.chip-warn::before {
  content: "!";
}
/* A wide table scrolls inside its own box, never the page. */
.vendor-copy table {
  display: block;
  max-width: 100%;
  overflow-x: auto;
}
.vendor-copy details {
  border-top: 1px solid var(--color-hairline);
  padding: 0.75rem 0;
}
.vendor-copy summary {
  cursor: pointer;
  font-weight: 600;
}
.vendor-intro {
  color: var(--color-ink-muted);
  font-size: 14px;
  line-height: 1.65;
}
.vendor-intro > * + * {
  margin-top: 0.6rem;
}
/* In the narrow right-hand column. */
.vendor-intro-card {
  font-size: 13px;
  line-height: 1.6;
}
.vendor-intro-card ul.chips {
  margin-bottom: 0;
}
.vendor-intro h2,
.vendor-intro h3 {
  color: var(--color-ink);
  font-size: 15px;
  font-weight: 600;
}
.vendor-intro ul:not(.chips),
.vendor-intro ol {
  padding-left: 1.25rem;
}
.vendor-intro strong {
  color: var(--color-ink);
  font-weight: 600;
}
.vendor-intro a {
  color: var(--color-accent-700);
  text-decoration: underline;
  text-underline-offset: 2px;
}
</style>

