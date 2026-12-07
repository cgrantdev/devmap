<template>
  <Layout>
    <Head><title>Coupon page — Vendor Dashboard</title></Head>
    <div class="max-w-3xl space-y-8">
      <div>
        <h1 class="text-2xl font-semibold text-[color:var(--color-ink)]">Coupon page</h1>
        <p class="text-[13px] text-[color:var(--color-ink-muted)] mt-1 leading-relaxed">
          Add your sales, COAs, location and business details to your Peptidemap pages.
          Our team reviews each one, usually within 3 business days, and it shows once approved.
        </p>
        <p class="text-[13px] mt-2">
          <a v-if="brand.page_url" :href="brand.page_url" target="_blank" rel="noopener" class="font-semibold text-[color:var(--color-accent-700)] hover:underline">View your coupon page ↗</a>
          <span v-else class="text-amber-800">Your coupon page is offline because you don't have a Peptidemap code right now. What you add here shows once it's back.</span>
        </p>
      </div>

      <p v-if="pageErrors.form" class="px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-[13px] text-amber-900">{{ pageErrors.form }}</p>

      <p v-if="!ready" class="px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-[13px] text-amber-900">
        This page turns on after a pending update. Please check back soon.
      </p>

      <template v-else>
        <!-- Sales -->
        <section class="bg-white rounded-xl border border-[color:var(--color-hairline)] p-6 space-y-4">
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

        <!-- COAs -->
        <section class="bg-white rounded-xl border border-[color:var(--color-hairline)] p-6 space-y-4">
          <div>
            <h2 class="text-[16px] font-semibold text-[color:var(--color-ink)]">COAs</h2>
            <p class="text-[12.5px] text-[color:var(--color-ink-muted)] mt-1 leading-relaxed">
              Certificates of analysis for your products. Approved COAs show in a "lab testing and COAs" section on your coupon page, marked as supplied by {{ brand.name }}.
            </p>
          </div>

          <div v-if="coas.length" class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div v-for="c in coas" :key="c.id" class="rounded-lg border border-[color:var(--color-hairline)] overflow-hidden">
              <a :href="c.file_url || c.image_url" target="_blank" rel="noopener" class="block bg-[color:var(--color-bg)]">
                <img v-if="c.image_url" :src="c.image_url" :alt="`${c.compound} COA`" class="w-full aspect-[3/4] object-cover object-top" />
                <div v-else class="w-full aspect-[3/4] flex items-center justify-center text-[11px] font-semibold uppercase tracking-wider text-[color:var(--color-ink-subtle)]">Open PDF</div>
              </a>
              <div class="p-2 text-[12px]">
                <span :class="pill(c.status)">{{ STATE_LABELS[c.status] }}</span>
                <div class="mt-1 font-semibold text-[color:var(--color-ink)] truncate">{{ c.compound }}</div>
                <div class="text-[color:var(--color-ink-subtle)] truncate">{{ [c.lab, c.purity, c.batch ? `Batch ${c.batch}` : null, c.tested_on_label].filter(Boolean).join(' · ') || '—' }}</div>
                <div v-if="c.product_id && productLabel(c.product_id)" class="text-[color:var(--color-ink-subtle)] truncate">For {{ productLabel(c.product_id) }}</div>
                <p v-if="c.status === 'rejected' && c.review_note" class="mt-1 text-red-800">"{{ c.review_note }}"</p>
                <button type="button" @click="removeCoa(c)" class="mt-1 text-[11px] font-semibold text-red-700 hover:text-red-900 underline">Remove</button>
              </div>
            </div>
          </div>

          <form @submit.prevent="submitCoa" class="pt-4 border-t border-[color:var(--color-hairline)] space-y-3">
            <h3 class="text-[13px] font-semibold text-[color:var(--color-ink)]">Upload a COA</h3>
            <div>
              <label for="coa-file" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">COA file</label>
              <input id="coa-file" ref="coaFileInput" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" @change="onCoaFile" class="block w-full text-[13px]" />
              <p class="mt-1 text-[11.5px] text-[color:var(--color-ink-subtle)]">JPG, PNG, WebP or PDF, up to {{ coaMaxMb }} MB.</p>
              <p v-if="coaForm.errors.file" role="alert" class="mt-1 text-[12px] text-red-600">{{ coaForm.errors.file }}</p>
            </div>
            <div v-if="coaIsPdf">
              <label for="coa-thumb" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Picture of the first page <span class="font-normal">(optional, shown on the card)</span></label>
              <input id="coa-thumb" ref="coaThumbInput" type="file" accept="image/jpeg,image/png,image/webp" @change="onCoaThumb" class="block w-full text-[13px]" />
              <p class="mt-1 text-[11.5px] text-[color:var(--color-ink-subtle)]">The PDF and this picture can be up to {{ coaMaxMb }} MB together.</p>
              <p v-if="coaForm.errors.thumbnail" role="alert" class="mt-1 text-[12px] text-red-600">{{ coaForm.errors.thumbnail }}</p>
            </div>
            <div v-if="coaProducts.length">
              <label for="coa-product" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Which of your products is this for? <span class="font-normal">(optional)</span></label>
              <select id="coa-product" v-model="coaForm.product_id" @change="onCoaProduct" :class="inputClass(coaForm.errors.product_id)">
                <option value="">Not one listing</option>
                <option v-for="p in coaProducts" :key="p.id" :value="String(p.id)">{{ p.label }}</option>
              </select>
              <p class="mt-1 text-[11.5px] text-[color:var(--color-ink-subtle)]">Pick one to show this report next to that product's price on your Peptidemap page.</p>
              <p v-if="coaForm.errors.product_id" class="mt-1 text-[12px] text-red-600">{{ coaForm.errors.product_id }}</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label for="coa-compound" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Product and size</label>
                <input id="coa-compound" v-model="coaForm.compound" type="text" maxlength="120" placeholder="e.g. BPC-157 10mg" :class="inputClass(coaForm.errors.compound)" />
                <p v-if="coaForm.errors.compound" class="mt-1 text-[12px] text-red-600">{{ coaForm.errors.compound }}</p>
              </div>
              <div>
                <label for="coa-lab" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Lab <span class="font-normal">(optional)</span></label>
                <input id="coa-lab" v-model="coaForm.lab" type="text" maxlength="120" placeholder="e.g. Janoshik" :class="inputClass(coaForm.errors.lab)" />
              </div>
              <div>
                <label for="coa-purity" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Purity result <span class="font-normal">(optional, as printed)</span></label>
                <input id="coa-purity" v-model="coaForm.purity" type="text" maxlength="40" placeholder="e.g. 99.4%" :class="inputClass(coaForm.errors.purity)" />
              </div>
              <div>
                <label for="coa-date" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Test date <span class="font-normal">(optional)</span></label>
                <input id="coa-date" v-model="coaForm.tested_on" type="date" :class="inputClass(coaForm.errors.tested_on)" />
                <p v-if="coaForm.errors.tested_on" class="mt-1 text-[12px] text-red-600">{{ coaForm.errors.tested_on }}</p>
              </div>
              <div v-if="coaProducts.length">
                <label for="coa-batch" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Batch number <span class="font-normal">(optional, as printed)</span></label>
                <input id="coa-batch" v-model="coaForm.batch" type="text" maxlength="80" :class="inputClass(coaForm.errors.batch)" />
                <p v-if="coaForm.errors.batch" class="mt-1 text-[12px] text-red-600">{{ coaForm.errors.batch }}</p>
              </div>
            </div>
            <div class="flex justify-end">
              <button type="submit" :disabled="coaForm.processing || !coaForm.file || !coaForm.compound.trim()" class="bg-[color:var(--color-ink)] text-white rounded-lg px-4 py-2 text-[13px] font-semibold disabled:opacity-40">
                {{ coaForm.processing ? 'Uploading…' : 'Send for review' }}
              </button>
            </div>
          </form>
        </section>

        <!-- Location -->
        <section class="bg-white rounded-xl border border-[color:var(--color-hairline)] p-6 space-y-4">
          <div>
            <h2 class="text-[16px] font-semibold text-[color:var(--color-ink)]">Location</h2>
            <p class="text-[12.5px] text-[color:var(--color-ink-muted)] mt-1 leading-relaxed">
              Your city and state or region show on your coupon page next to where you ship, for example "Ships from Austin, Texas".
              <template v-if="location.country">Your country is {{ location.country }}; to change it, edit your profile.</template>
            </p>
          </div>
          <p class="text-[13px] text-[color:var(--color-ink)]">
            Now: <strong>{{ placeLine(location.city, location.region) }}</strong>
          </p>
          <p v-if="location.pending" class="px-3 py-2 rounded-lg bg-amber-50 border border-amber-200 text-[12.5px] text-amber-900">
            Waiting for review since {{ location.pending.submitted_label }}: {{ placeLine(location.pending.city, location.pending.region) }}.
            Sending again replaces this request.
          </p>
          <p v-else-if="location.last?.status === 'rejected'" class="px-3 py-2 rounded-lg bg-red-50 border border-red-200 text-[12.5px] text-red-900">
            Your request for {{ placeLine(location.last.city, location.last.region) }} was not approved<template v-if="location.last.review_note">: "{{ location.last.review_note }}"</template>.
          </p>
          <form @submit.prevent="submitLocation" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label for="loc-city" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">City</label>
              <input id="loc-city" v-model="locationForm.city" type="text" maxlength="80" :class="inputClass(locationForm.errors.city)" />
              <p v-if="locationForm.errors.city" class="mt-1 text-[12px] text-red-600">{{ locationForm.errors.city }}</p>
            </div>
            <div>
              <label for="loc-region" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">State or region</label>
              <input id="loc-region" v-model="locationForm.region" type="text" maxlength="80" :class="inputClass(locationForm.errors.region)" />
            </div>
            <div class="sm:col-span-2 flex justify-end">
              <button type="submit" :disabled="locationForm.processing" class="bg-[color:var(--color-ink)] text-white rounded-lg px-4 py-2 text-[13px] font-semibold disabled:opacity-40">
                {{ locationForm.processing ? 'Sending…' : 'Send for review' }}
              </button>
            </div>
          </form>
        </section>

        <!-- Business details -->
        <section v-if="details" class="bg-white rounded-xl border border-[color:var(--color-hairline)] p-6 space-y-4">
          <div>
            <h2 class="text-[16px] font-semibold text-[color:var(--color-ink)]">Business details</h2>
            <p class="text-[12.5px] text-[color:var(--color-ink-muted)] mt-1 leading-relaxed">
              Your company's legal name shows at the top of your Peptidemap page. Your returns line shows where shoppers compare you with similar vendors. We check each change before it shows.
            </p>
          </div>
          <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-[13px]">
            <div>
              <dt class="text-[11px] text-[color:var(--color-ink-subtle)]">Legal company name now</dt>
              <dd class="font-semibold text-[color:var(--color-ink)] break-words">{{ details.legal_name || 'not set' }}</dd>
            </div>
            <div>
              <dt class="text-[11px] text-[color:var(--color-ink-subtle)]">Returns line now</dt>
              <dd class="font-semibold text-[color:var(--color-ink)] break-words">{{ details.returns_summary || 'not set' }}</dd>
            </div>
          </dl>
          <p v-if="details.pending" class="px-3 py-2 rounded-lg bg-amber-50 border border-amber-200 text-[12.5px] text-amber-900">
            Waiting for review since {{ details.pending.submitted_label }}: {{ detailsLine(details.pending.changes) }}.
            Sending again replaces this request.
          </p>
          <p v-else-if="details.last?.status === 'rejected'" class="px-3 py-2 rounded-lg bg-red-50 border border-red-200 text-[12.5px] text-red-900">
            Your request ({{ detailsLine(details.last.changes) }}) was not approved<template v-if="details.last.review_note">: "{{ details.last.review_note }}"</template>.
          </p>
          <form @submit.prevent="submitDetails" class="space-y-3">
            <div>
              <label for="biz-legal-name" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Legal company name</label>
              <input id="biz-legal-name" v-model="detailsForm.legal_name" type="text" maxlength="160" placeholder="For example: Acme Labs LLC" :class="inputClass(detailsForm.errors.legal_name)" />
              <p v-if="detailsForm.errors.legal_name" class="mt-1 text-[12px] text-red-600">{{ detailsForm.errors.legal_name }}</p>
            </div>
            <div>
              <label for="biz-returns" class="block text-[12px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Your returns policy in one line</label>
              <input id="biz-returns" v-model="detailsForm.returns_summary" type="text" maxlength="120" placeholder="For example: Unopened items can be returned within 30 days" :class="inputClass(detailsForm.errors.returns_summary)" />
              <p class="mt-1 text-[11.5px] text-[color:var(--color-ink-subtle)]">{{ (detailsForm.returns_summary || '').length }} of 120 characters</p>
              <p v-if="detailsForm.errors.returns_summary" class="mt-1 text-[12px] text-red-600">{{ detailsForm.errors.returns_summary }}</p>
            </div>
            <div class="flex justify-end">
              <button type="submit" :disabled="detailsForm.processing" class="bg-[color:var(--color-ink)] text-white rounded-lg px-4 py-2 text-[13px] font-semibold disabled:opacity-40">
                {{ detailsForm.processing ? 'Sending…' : 'Send for review' }}
              </button>
            </div>
          </form>
        </section>
      </template>
    </div>
  </Layout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import Layout from './Layout.vue'
import { coaSizeErrors, kbToMb } from '@/utils/coaUpload'

const props = defineProps({
  ready: { type: Boolean, default: false },
  // { name, code, page_url }
  brand: { type: Object, required: true },
  // [{ id, title, description, percent, code, starts_label, ends_label, state, review_note }]
  sales: { type: Array, default: () => [] },
  // COA cards with { status, review_note }
  coas: { type: Array, default: () => [] },
  // { city, region, country, pending, last }
  location: { type: Object, default: () => ({}) },
  // { legal_name, returns_summary, pending: { changes, submitted_label }, last }, or null before the update
  details: { type: Object, default: null },
  maxPending: { type: Number, default: 10 },
  // [{ id, label }]: the vendor's listings, once COAs can name one.
  coaProducts: { type: Array, default: () => [] },
  // Largest COA upload in KB, first-page picture included (CoaUpload::MAX_KB).
  coaMaxKb: { type: Number, default: 4608 },
})

const page = usePage()
const pageErrors = computed(() => page.props.errors || {})

const STATE_LABELS = {
  pending: 'Waiting for review',
  approved: 'Approved',
  rejected: 'Not approved',
  live: 'Live',
  scheduled: 'Scheduled',
  ended: 'Ended',
}

function pill(state) {
  const tone = {
    pending: 'bg-amber-100 text-amber-900',
    approved: 'bg-emerald-100 text-emerald-800',
    live: 'bg-emerald-100 text-emerald-800',
    scheduled: 'bg-sky-100 text-sky-800',
    rejected: 'bg-red-100 text-red-800',
    ended: 'bg-slate-100 text-slate-600',
  }[state] || 'bg-slate-100 text-slate-600'
  return `inline-block text-[10px] uppercase tracking-wider font-bold px-1.5 py-0.5 rounded ${tone}`
}

function inputClass(error) {
  return ['ui-input w-full', error ? 'border-red-500' : '']
}

function placeLine(city, region) {
  const parts = [city, region].filter(Boolean)
  return parts.length ? parts.join(', ') : 'not set'
}

// --- Sales ---------------------------------------------------------------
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

// --- COAs ----------------------------------------------------------------
const coaFileInput = ref(null)
const coaThumbInput = ref(null)
const coaForm = useForm({ file: null, thumbnail: null, compound: '', lab: '', purity: '', tested_on: '', product_id: '', batch: '' })

const productLabels = computed(() => Object.fromEntries(props.coaProducts.map((p) => [String(p.id), p.label])))

function productLabel(id) {
  return productLabels.value[String(id)] || ''
}

// Picking a listing fills "Product and size" when it is still empty.
function onCoaProduct() {
  if (coaForm.product_id && !coaForm.compound.trim()) {
    coaForm.compound = productLabel(coaForm.product_id).slice(0, 120)
  }
}
const coaIsPdf = computed(() => {
  const f = coaForm.file
  return !!f && (f.type === 'application/pdf' || /\.pdf$/i.test(f.name || ''))
})

const coaMaxMb = kbToMb(props.coaMaxKb)

// Over the cap, nginx would answer with its own error page.
function checkCoaSize() {
  coaForm.clearErrors('file', 'thumbnail')
  const errors = coaSizeErrors(coaForm.file, coaForm.thumbnail, props.coaMaxKb)
  if (errors) coaForm.setError(errors)
  return !errors
}

function onCoaFile(event) {
  coaForm.file = event.target.files?.[0] || null
  if (!coaIsPdf.value) coaForm.thumbnail = null
  checkCoaSize()
}

function onCoaThumb(event) {
  coaForm.thumbnail = event.target.files?.[0] || null
  checkCoaSize()
}

function submitCoa() {
  if (!checkCoaSize()) return
  coaForm.post('/vendor/coupon-page/coas', {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      coaForm.reset()
      if (coaFileInput.value) coaFileInput.value.value = ''
      if (coaThumbInput.value) coaThumbInput.value.value = ''
    },
  })
}

function removeCoa(c) {
  if (!confirm(`Remove the ${c.compound} COA?`)) return
  router.delete(`/vendor/coupon-page/coas/${c.id}`, { preserveScroll: true })
}

// --- Location ------------------------------------------------------------
const locationForm = useForm({
  city: props.location?.pending?.city ?? props.location?.city ?? '',
  region: props.location?.pending?.region ?? props.location?.region ?? '',
})

function submitLocation() {
  locationForm.post('/vendor/coupon-page/location', { preserveScroll: true })
}

// --- Business details ----------------------------------------------------
const DETAIL_LABELS = { legal_name: 'legal company name', returns_summary: 'returns line' }

// A waiting request lists only the fields it changes; null means "clear it".
function detailValue(field) {
  const pending = props.details?.pending?.changes || {}
  const value = field in pending ? pending[field] : props.details?.[field]
  return value ?? ''
}

function detailsLine(changes) {
  return Object.entries(changes || {})
    .map(([field, value]) => `${DETAIL_LABELS[field] || field} ${value ? `"${value}"` : 'removed'}`)
    .join(', ')
}

const detailsForm = useForm({
  legal_name: detailValue('legal_name'),
  returns_summary: detailValue('returns_summary'),
})

function submitDetails() {
  detailsForm.post('/vendor/coupon-page/details', { preserveScroll: true })
}
</script>
