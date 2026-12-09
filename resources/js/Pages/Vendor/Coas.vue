<template>
  <Layout>
    <Head><title>COAs — Vendor Dashboard</title></Head>
    <div class="max-w-3xl space-y-8">
      <div>
        <h1 class="text-2xl font-semibold text-[color:var(--color-ink)]">COAs</h1>
        <p class="text-[13px] text-[color:var(--color-ink-muted)] mt-1 leading-relaxed">
          Certificates of analysis for your products. Approved COAs show in a "lab testing and COAs" section on your coupon page, marked as supplied by {{ brand.name }}.
          Our team reviews each one, usually within 3 business days.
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
      <section v-else class="bg-white rounded-xl border border-[color:var(--color-hairline)] p-6 space-y-4">
        <h2 class="text-[16px] font-semibold text-[color:var(--color-ink)]">Your COAs</h2>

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
        <p v-else class="text-[13px] text-[color:var(--color-ink-muted)]">No COAs yet.</p>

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
    </div>
  </Layout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import Layout from './Layout.vue'
import { coaSizeErrors, kbToMb } from '@/utils/coaUpload'
import { STATE_LABELS, inputClass, pill } from '@/utils/vendorReview'

const props = defineProps({
  ready: { type: Boolean, default: false },
  // { name, code, page_url }
  brand: { type: Object, required: true },
  // COA cards with { status, review_note }
  coas: { type: Array, default: () => [] },
  maxPending: { type: Number, default: 10 },
  // [{ id, label }]: the vendor's listings, once COAs can name one.
  coaProducts: { type: Array, default: () => [] },
  // Largest COA upload in KB, first-page picture included (CoaUpload::MAX_KB).
  coaMaxKb: { type: Number, default: 4608 },
})

const page = usePage()
const pageErrors = computed(() => page.props.errors || {})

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
</script>
