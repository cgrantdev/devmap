<template>
  <ModernLayout>
    <Head>
      <title>{{ brand ? `Get your ${brand.name} badge — Peptidemap` : 'Vendor Badges — Peptidemap' }}</title>
      <meta name="description" content="Copy-paste a Peptidemap badge onto your vendor site. Shows your live rating, backlinks to your Peptidemap listing, and gives your visitors social proof." />
      <meta name="robots" content="index,follow" />
    </Head>

    <!-- Landing (no brand chosen yet) -->
    <section v-if="!brand" class="border-b border-[color:var(--color-hairline)]">
      <div class="max-w-[900px] mx-auto px-6 lg:px-10 py-12">
        <h1 class="ui-display text-3xl md:text-4xl font-semibold text-[color:var(--color-ink)] mb-3">Vendor Badges</h1>
        <p class="text-[color:var(--color-ink-muted)] leading-relaxed mb-6 max-w-2xl">
          Show visitors you're listed on Peptidemap. The badge carries our logo and www.peptidemap.com, links to your listing, and comes in light and dark styles.
        </p>

        <div class="mb-6">
          <label class="block text-[13px] font-semibold text-[color:var(--color-ink-muted)] mb-2">Find your vendor</label>
          <input
            v-model="search"
            type="text"
            placeholder="Type your brand name…"
            class="w-full h-11 px-4 rounded-[10px] border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none text-[15px]"
          />
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-[560px] overflow-y-auto pr-2">
          <a
            v-for="v in filteredVendors"
            :key="v.slug"
            :href="`/for-vendors/badge/${v.slug}`"
            class="ui-focus flex items-center justify-between px-4 py-3 rounded-[10px] border border-[color:var(--color-hairline)] bg-white hover:border-[color:var(--color-accent-400)] hover:bg-[color:var(--color-accent-50)] transition-colors"
          >
            <div>
              <div class="text-[14px] font-semibold text-[color:var(--color-ink)]">{{ v.name }}</div>
              <div v-if="v.rating_count > 0" class="text-[11px] text-[color:var(--color-ink-subtle)] mt-0.5">
                ★ {{ v.rating_average.toFixed(1) }} · {{ v.rating_count }} reviews
              </div>
            </div>
            <svg class="w-4 h-4 text-[color:var(--color-ink-subtle)]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18l6-6-6-6"/></svg>
          </a>
        </div>
        <p v-if="filteredVendors.length === 0" class="text-[13px] text-[color:var(--color-ink-subtle)] mt-4">
          No vendor matches “{{ search }}”. If you're a vendor and not yet listed, <a href="/become-a-vendor" class="text-[color:var(--color-accent-600)] underline">get listed here</a>.
        </p>
      </div>
    </section>

    <!-- Per-vendor badge page -->
    <template v-else>
      <section class="border-b border-[color:var(--color-hairline)]">
        <div class="max-w-[900px] mx-auto px-6 lg:px-10 py-10">
          <div class="text-[11px] uppercase tracking-wider font-semibold text-[color:var(--color-ink-subtle)] mb-2">Vendor Badges</div>
          <h1 class="ui-display text-3xl md:text-4xl font-semibold text-[color:var(--color-ink)] mb-3">
            {{ brand.name }}'s Peptidemap badge
          </h1>
          <p class="text-[color:var(--color-ink-muted)] leading-relaxed max-w-2xl">
            Pick a style, copy the snippet, paste it anywhere on your site — checkout page, footer, "About us", product cards. Each embed is a backlink to your Peptidemap listing and includes UTM tracking so both sides can see the traffic.
          </p>
          <div class="mt-4 text-[13px] text-[color:var(--color-ink-muted)]">
            <template v-if="stats.has_rating">
              <strong class="text-[color:var(--color-ink)]">★ {{ stats.rating }} / 5</strong>
              · {{ stats.rating_count }} reviews ·
            </template>
            {{ stats.product_count }} listed products
          </div>
        </div>
      </section>

      <section>
        <div class="max-w-[900px] mx-auto px-6 lg:px-10 py-10 space-y-10">
          <div
            v-for="v in variants"
            :key="v.id"
            class="border border-[color:var(--color-hairline)] rounded-[12px] p-6 bg-white"
          >
            <div class="flex items-center justify-between mb-4 gap-4 flex-wrap">
              <h2 class="text-[18px] font-semibold text-[color:var(--color-ink)]">{{ v.label }}</h2>
              <div class="text-[11px] text-[color:var(--color-ink-subtle)] ui-mono">{{ v.width }} × {{ v.height }}</div>
            </div>

            <!-- Live preview on the kind of background it is made for, so
                 vendors see what it'll look like on their site. Clicking
                 it opens the listing like the embed does (no UTM, so our
                 own page doesn't count as badge traffic). -->
            <div
              class="mb-5 p-6 rounded-[10px] border flex items-center justify-center"
              :class="v.dark ? 'bg-[#020617] border-[#1E293B]' : 'bg-[color:var(--color-bg)] border-[color:var(--color-hairline)]'"
            >
              <a
                :href="brand.brand_url"
                target="_blank"
                rel="noopener"
                title="Opens your Peptidemap listing in a new tab"
                class="ui-focus inline-flex rounded-[12px] transition-transform duration-150 hover:-translate-y-0.5"
              >
                <img
                  :src="`/badge/${brand.slug}.svg?${v.query}`"
                  :alt="`${brand.name} badge, ${v.label}`"
                  :width="v.width"
                  :height="v.height"
                  loading="lazy"
                />
              </a>
            </div>

            <label class="block text-[11px] uppercase tracking-wider font-semibold text-[color:var(--color-ink-subtle)] mb-2">
              Embed HTML
            </label>
            <div class="relative">
              <pre class="bg-[#0F172A] text-slate-100 rounded-[10px] p-4 pr-24 overflow-x-auto text-[12px] leading-relaxed font-mono whitespace-pre-wrap">{{ snippets[v.id] }}</pre>
              <button
                @click="copy(v.id, snippets[v.id])"
                type="button"
                class="absolute top-3 right-3 h-8 px-3 rounded-[6px] text-[12px] font-semibold bg-white/10 hover:bg-white/20 text-white/90 hover:text-white transition-colors"
              >
                {{ copied === v.id ? '✓ Copied' : 'Copy' }}
              </button>
            </div>
          </div>

          <!-- Optional disclosure line some vendors place under the badge. -->
          <div v-if="partnerNote" class="border border-[color:var(--color-hairline)] rounded-[12px] p-6 bg-white">
            <h2 class="text-[18px] font-semibold text-[color:var(--color-ink)] mb-2">Optional partner note</h2>
            <p class="text-[13px] text-[color:var(--color-ink-muted)] mb-4">Paste this right under the badge if you want to disclose the partnership.</p>
            <div class="mb-5 p-4 rounded-[10px] bg-[color:var(--color-bg)] border border-[color:var(--color-hairline)]" v-html="partnerNote" />
            <div class="relative">
              <pre class="bg-[#0F172A] text-slate-100 rounded-[10px] p-4 pr-24 overflow-x-auto text-[12px] leading-relaxed font-mono whitespace-pre-wrap">{{ partnerNote }}</pre>
              <button
                @click="copy('partner-note', partnerNote)"
                type="button"
                class="absolute top-3 right-3 h-8 px-3 rounded-[6px] text-[12px] font-semibold bg-white/10 hover:bg-white/20 text-white/90 hover:text-white transition-colors"
              >
                {{ copied === 'partner-note' ? '✓ Copied' : 'Copy' }}
              </button>
            </div>
          </div>

          <div class="border border-[color:var(--color-hairline)] rounded-[12px] p-6 bg-[color:var(--color-bg)]">
            <h3 class="text-[15px] font-semibold text-[color:var(--color-ink)] mb-3">Notes</h3>
            <ul class="space-y-2 text-[13px] text-[color:var(--color-ink-muted)]">
              <li class="flex items-start gap-2"><span class="text-[color:var(--color-accent-600)] mt-1">·</span>Badges update by themselves (ratings refresh hourly), so there is no need to re-embed</li>
              <li class="flex items-start gap-2"><span class="text-[color:var(--color-accent-600)] mt-1">·</span>Link opens in a new tab, is <code class="ui-mono text-[12px] bg-white px-1 rounded">rel="noopener"</code>, and includes UTM tags so you can see the traffic in your own analytics</li>
              <li class="flex items-start gap-2"><span class="text-[color:var(--color-accent-600)] mt-1">·</span>SVG scales sharp at any DPI — safe to use on retina / mobile</li>
              <li class="flex items-start gap-2"><span class="text-[color:var(--color-accent-600)] mt-1">·</span>No JavaScript required</li>
              <li class="flex items-start gap-2"><span class="text-[color:var(--color-accent-600)] mt-1">·</span>Questions? Email <a href="mailto:info@peptidemap.com" class="text-[color:var(--color-accent-600)] underline">info@peptidemap.com</a></li>
            </ul>
          </div>
        </div>
      </section>
    </template>
  </ModernLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import ModernLayout from '@/Pages/Layouts/ModernLayout.vue'

const props = defineProps({
  brand: { type: Object, default: null },
  stats: { type: Object, default: () => ({}) },
  variants: { type: Array, default: () => [] },
  snippets: { type: Object, default: () => ({}) },
  partnerNote: { type: String, default: '' },
  vendors: { type: Array, default: () => [] },
})

const search = ref('')
const copied = ref(null)

const filteredVendors = computed(() => {
  const q = search.value.trim().toLowerCase()
  if (!q) return props.vendors
  return props.vendors.filter(v => v.name.toLowerCase().includes(q))
})

async function copy(key, text) {
  try {
    await navigator.clipboard.writeText(text)
    copied.value = key
    setTimeout(() => { if (copied.value === key) copied.value = null }, 1800)
  } catch {}
}
</script>
