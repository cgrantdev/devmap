<template>
  <ModernLayout>
    <Head>
      <title>{{ seo.title }}</title>
      <meta name="description" :content="seo.description" />
      <link rel="canonical" :href="seo.canonical" />
    </Head>

    <section class="border-b border-[color:var(--color-hairline)]">
      <div class="max-w-[1000px] mx-auto px-6 lg:px-10 py-10">
        <div class="text-[11px] uppercase tracking-wider font-semibold text-[color:var(--color-accent-600)] mb-2">
          Vendor-named labs
        </div>
        <h1 class="ui-display text-3xl md:text-4xl font-semibold text-[color:var(--color-ink)] mb-3">
          Third-Party Testing Labs
        </h1>
        <p class="text-[color:var(--color-ink-muted)] leading-relaxed max-w-3xl text-[15px]">
          Not every vendor publishes testing. This page groups listed vendors by the third-party lab they name on their storefront. Peptidemap does not test products.
        </p>
      </div>
    </section>

    <section class="border-b border-[color:var(--color-hairline)]">
      <div class="max-w-[1000px] mx-auto px-6 lg:px-10 py-8">
        <aside
          id="abc-news-peptide-testing"
          class="border border-[color:var(--color-hairline)] rounded-[12px] bg-[color:var(--color-bg)] p-6"
          aria-labelledby="abc-news-peptide-testing-heading"
        >
          <h2 id="abc-news-peptide-testing-heading" class="text-[15px] font-semibold text-[color:var(--color-ink)] mb-2">
            Outside lab testing of unapproved peptides: ABC News, 9 December 2026
          </h2>
          <p class="text-[13px] text-[color:var(--color-ink-muted)] leading-relaxed">
            As of 10 December 2026: ABC News reported that its Investigative and Medical units purchased 22 vials of unapproved peptides online and that, according to results from an independent testing laboratory, 14 of the 22 failed at least one major safety, purity or dosing standard. ABC listed three vials that did not contain the substance named on the label, four with sterility concerns, five that did not match FDA dosage thresholds, and three with potentially dangerous endotoxin contamination. Those category counts are ABC's and may overlap.
          </p>
          <p class="text-[13px] text-[color:var(--color-ink-muted)] leading-relaxed mt-2">
            This is one outlet's test of a small sample, not a rate for any group of sellers. ABC does not name the laboratory. Peptidemap does not test products, and the labs listed below are the ones vendors name on their own storefronts.
          </p>
          <p class="text-[12px] text-[color:var(--color-ink-subtle)] mt-3">
            Source:
            <a
              href="https://abcnews.com/US/unknown-abc-news-investigation-shows-potential-dangers-wellness/story?id=138761762"
              target="_blank"
              rel="noopener noreferrer"
              class="underline"
            >ABC News, “‘Something entirely unknown’: ABC News investigation shows potential dangers of wellness peptides,” 9 December 2026</a>.
          </p>
        </aside>

        <aside
          id="tga-peptide-testing"
          class="mt-4 border border-[color:var(--color-hairline)] rounded-[12px] bg-[color:var(--color-bg)] p-6"
          aria-labelledby="tga-peptide-testing-heading"
        >
          <h2 id="tga-peptide-testing-heading" class="text-[15px] font-semibold text-[color:var(--color-ink)] mb-2">
            Outside lab testing of unapproved peptides: Australia's TGA, 18 December 2026
          </h2>
          <p class="text-[13px] text-[color:var(--color-ink-muted)] leading-relaxed">
            As of 18 December 2026: Australia's Therapeutic Goods Administration (TGA) published laboratory testing of unapproved peptide products from an Australian online seller. TGA found multiple products labeled as containing TB-500 with no detectable TB-500, a product labeled PAL GHK containing Brilliant Blue FCF (a synthetic blue colorant) and no detectable PAL GHK, and a product labeled GHK-Cu containing more than six times the labeled amount.
          </p>
          <p class="text-[13px] text-[color:var(--color-ink-muted)] leading-relaxed mt-2">
            These findings come from one regulator's testing of one seller's unapproved products in Australia, not a rate for all sellers. Peptidemap does not test products, and the labs listed below are the ones vendors name on their own storefronts.
          </p>
          <p class="text-[12px] text-[color:var(--color-ink-subtle)] mt-3">
            Source: Therapeutic Goods Administration (Australia), “TGA testing finds unapproved peptides do not contain what their labels claim,” safety advisory, 18 December 2026 (not linked; the advisory names the seller).
          </p>
        </aside>
      </div>
    </section>

    <section>
      <div class="max-w-[1000px] mx-auto px-6 lg:px-10 py-10 space-y-8">
        <div
          v-for="lab in lab_sections"
          :key="lab.key"
          class="border border-[color:var(--color-hairline)] rounded-[12px] bg-white overflow-hidden"
        >
          <div class="p-6 border-b border-[color:var(--color-hairline)]">
            <div class="flex items-center justify-between gap-4 flex-wrap">
              <div>
                <h2 class="text-[18px] font-semibold text-[color:var(--color-ink)]">{{ lab.name }}</h2>
                <div class="text-[12px] text-[color:var(--color-ink-subtle)] mt-0.5">
                  {{ lab.country }} · {{ lab.vendor_count }} {{ lab.vendor_count === 1 ? 'vendor' : 'vendors' }}
                </div>
              </div>
            </div>
            <p class="text-[13px] text-[color:var(--color-ink-muted)] mt-3">{{ lab.note }}</p>
          </div>
          <ul class="divide-y divide-[color:var(--color-hairline-soft)]">
            <li v-for="v in lab.vendors" :key="v.slug">
              <a :href="`/brand/${v.slug}`" class="flex items-center justify-between px-6 py-3 hover:bg-[color:var(--color-accent-50)]/40 transition-colors">
                <div>
                  <div class="text-[14px] font-medium text-[color:var(--color-ink)]">{{ v.name }}</div>
                  <div v-if="v.location" class="text-[11px] text-[color:var(--color-ink-subtle)] mt-0.5">Ships from {{ v.location }}</div>
                </div>
                <svg class="w-4 h-4 text-[color:var(--color-ink-subtle)]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18l6-6-6-6"/></svg>
              </a>
            </li>
          </ul>
        </div>

        <div v-if="unspecified.length" class="border border-[color:var(--color-hairline)] rounded-[12px] bg-[color:var(--color-bg)] p-6">
          <h2 class="text-[15px] font-semibold text-[color:var(--color-ink)] mb-2">Lab not specified</h2>
          <p class="text-[13px] text-[color:var(--color-ink-muted)] mb-4">
            These vendors haven't publicly disclosed which lab handles their testing. Ask before you buy — most will name their lab on request.
          </p>
          <div class="flex flex-wrap gap-2">
            <a
              v-for="v in unspecified"
              :key="v.slug"
              :href="`/brand/${v.slug}`"
              class="ui-focus inline-flex items-center px-3 py-1.5 rounded-full border border-[color:var(--color-hairline)] bg-white text-[12px] text-[color:var(--color-ink)] hover:border-[color:var(--color-accent-400)] transition-colors"
            >
              {{ v.name }}
            </a>
          </div>
        </div>
      </div>
    </section>
  </ModernLayout>
</template>

<script setup>
import { Head } from '@inertiajs/vue3'
import ModernLayout from '@/Pages/Layouts/ModernLayout.vue'

defineProps({
  lab_sections: { type: Array, default: () => [] },
  unspecified: { type: Array, default: () => [] },
  seo: { type: Object, default: () => ({}) },
})
</script>
