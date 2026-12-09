<template>
  <Layout>
    <Head><title>Coupon page — Vendor Dashboard</title></Head>
    <div class="max-w-3xl space-y-8">
      <div>
        <h1 class="text-2xl font-semibold text-[color:var(--color-ink)]">Coupon page</h1>
        <p class="text-[13px] text-[color:var(--color-ink-muted)] mt-1 leading-relaxed">
          Post your sales on your Peptidemap coupon page.
          Our team reviews each one, usually within 3 business days, and it shows once approved.
        </p>
        <p class="text-[13px] mt-2">
          <a v-if="brand.page_url" :href="brand.page_url" target="_blank" rel="noopener" class="font-semibold text-[color:var(--color-accent-700)] hover:underline">View your coupon page ↗</a>
          <span v-else class="text-amber-800">Your coupon page is offline because you don't have a Peptidemap code right now. What you add here shows once it's back.</span>
        </p>
        <p class="text-[12.5px] text-[color:var(--color-ink-muted)] mt-2">
          Looking for
          <Link href="/vendor/coas" class="font-semibold text-[color:var(--color-accent-700)] hover:underline">COAs</Link>,
          <Link href="/vendor/location" class="font-semibold text-[color:var(--color-accent-700)] hover:underline">location</Link>
          or
          <Link href="/vendor/business-details" class="font-semibold text-[color:var(--color-accent-700)] hover:underline">business details</Link>?
          They have their own pages in the menu now.
        </p>
      </div>

      <p v-if="pageErrors.form" class="px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-[13px] text-amber-900">{{ pageErrors.form }}</p>

      <p v-if="!ready" class="px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-[13px] text-amber-900">
        This page turns on after a pending update. Please check back soon.
      </p>
      <section v-else class="bg-white rounded-xl border border-[color:var(--color-hairline)] p-6 space-y-4">
        <div>
          <h2 class="text-[16px] font-semibold text-[color:var(--color-ink)]">Sales</h2>
          <p class="text-[12.5px] text-[color:var(--color-ink-muted)] mt-1 leading-relaxed">
            While a sale runs, your coupon page shows: <em>"Current {{ brand.name }} sale: {your sale line} until {end date}."</em>
            It disappears when the sale ends.
          </p>
        </div>

        <div v-if="sales.length" class="space-y-2">
          <div v-for="s in sales" :key="s.id" class="rounded-lg border border-[color:var(--color-hairline)] px-4 py-3">
            <div class="flex items-start justify-between gap-3">
              <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                  <span :class="pill(s.state)">{{ STATE_LABELS[s.state] }}</span>
                  <span class="text-[14px] font-semibold text-[color:var(--color-ink)]">{{ s.title }}</span>
                </div>
                <div class="text-[12px] text-[color:var(--color-ink-muted)] mt-1">
                  <span v-if="s.percent != null">{{ s.percent }}% off</span>
                  <span v-if="s.code"><template v-if="s.percent != null"> · </template>code <span class="ui-mono font-semibold">{{ s.code }}</span></span>
                  <span v-if="s.starts_label"> · starts {{ s.starts_label }}</span>
                  <span v-if="s.ends_label"> · ends {{ s.ends_label }}</span>
                </div>
                <p v-if="s.state === 'rejected' && s.review_note" class="mt-1 text-[12px] text-red-800">Reviewer note: "{{ s.review_note }}"</p>
              </div>
              <button
                v-if="['pending', 'rejected', 'live', 'scheduled'].includes(s.state)"
                type="button"
                @click="removeSale(s)"
                class="flex-shrink-0 text-[12px] font-semibold text-red-700 hover:text-red-900 underline"
              >{{ ['live', 'scheduled'].includes(s.state) ? 'End now' : 'Withdraw' }}</button>
            </div>
          </div>
        </div>

        <form @submit.prevent="submitSale" class="pt-4 border-t border-[color:var(--color-hairline)] space-y-3">
          <h3 class="text-[13px] font-semibold text-[color:var(--color-ink)]">Post a sale</h3>
          <div>
            <label for="sale-title" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Sale line <span class="font-normal">({{ saleForm.title.length }} / 160)</span></label>
            <input id="sale-title" v-model="saleForm.title" type="text" maxlength="160" placeholder="e.g. 25% off sitewide for Black Friday" :class="inputClass(saleForm.errors.title)" />
            <p v-if="saleForm.errors.title" class="mt-1 text-[12px] text-red-600">{{ saleForm.errors.title }}</p>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label for="sale-percent" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Percent off <span class="font-normal">(optional)</span></label>
              <input id="sale-percent" v-model="saleForm.percent" type="number" min="1" max="100" step="0.5" :class="inputClass(saleForm.errors.percent)" />
              <p v-if="saleForm.errors.percent" class="mt-1 text-[12px] text-red-600">{{ saleForm.errors.percent }}</p>
            </div>
            <div>
              <label for="sale-code" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Sale code <span class="font-normal">(optional, if shoppers need one)</span></label>
              <input id="sale-code" v-model="saleForm.code" type="text" maxlength="64" :class="inputClass(saleForm.errors.code)" />
              <p v-if="saleForm.errors.code" class="mt-1 text-[12px] text-red-600">{{ saleForm.errors.code }}</p>
            </div>
            <div>
              <label for="sale-starts" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Starts <span class="font-normal">(optional, Eastern time)</span></label>
              <input id="sale-starts" v-model="saleForm.starts_at" type="datetime-local" :class="inputClass(saleForm.errors.starts_at)" />
              <p v-if="saleForm.errors.starts_at" class="mt-1 text-[12px] text-red-600">{{ saleForm.errors.starts_at }}</p>
            </div>
            <div>
              <label for="sale-ends" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Ends <span class="font-normal">(Eastern time)</span></label>
              <input id="sale-ends" v-model="saleForm.ends_at" type="datetime-local" :class="inputClass(saleForm.errors.ends_at)" />
              <p v-if="saleForm.errors.ends_at" class="mt-1 text-[12px] text-red-600">{{ saleForm.errors.ends_at }}</p>
            </div>
          </div>
          <div>
            <label for="sale-details" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Details <span class="font-normal">(optional: exclusions, minimum order)</span></label>
            <textarea id="sale-details" v-model="saleForm.description" rows="2" maxlength="500" :class="inputClass(saleForm.errors.description)"></textarea>
          </div>
          <label v-if="brand.code" class="flex items-center gap-2 text-[13px] text-[color:var(--color-ink)]">
            <input v-model="saleForm.stacks_with_affiliate" type="checkbox" class="rounded" />
            <!-- One wrapping line next to the checkbox on phones; from sm up
                 the wrapper drops out so the layout matches the original. -->
            <span class="sm:contents">Shoppers can use this sale together with code <span class="ui-mono font-semibold">{{ brand.code }}</span></span>
          </label>
          <div class="flex justify-end">
            <button type="submit" :disabled="saleForm.processing || !saleForm.title.trim() || !saleForm.ends_at" class="bg-[color:var(--color-ink)] text-white rounded-lg px-4 py-2 text-[13px] font-semibold disabled:opacity-40">
              {{ saleForm.processing ? 'Sending…' : 'Send for review' }}
            </button>
          </div>
        </form>
      </section>
    </div>
  </Layout>
</template>

<script setup>
import { computed } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import Layout from './Layout.vue'
import { STATE_LABELS, inputClass, pill } from '@/utils/vendorReview'

defineProps({
  ready: { type: Boolean, default: false },
  // { name, code, page_url }
  brand: { type: Object, required: true },
  // [{ id, title, description, percent, code, starts_label, ends_label, state, review_note }]
  sales: { type: Array, default: () => [] },
  maxPending: { type: Number, default: 10 },
})

const page = usePage()
const pageErrors = computed(() => page.props.errors || {})

const saleForm = useForm({
  title: '',
  description: '',
  percent: '',
  code: '',
  starts_at: '',
  ends_at: '',
  stacks_with_affiliate: false,
})

function submitSale() {
  saleForm.post('/vendor/coupon-page/sales', {
    preserveScroll: true,
    onSuccess: () => saleForm.reset(),
  })
}

function removeSale(s) {
  const ending = ['live', 'scheduled'].includes(s.state)
  if (!confirm(ending ? `End "${s.title}" now? It disappears from your coupon page.` : `Withdraw "${s.title}"?`)) return
  router.delete(`/vendor/coupon-page/sales/${s.id}`, { preserveScroll: true })
}
</script>
