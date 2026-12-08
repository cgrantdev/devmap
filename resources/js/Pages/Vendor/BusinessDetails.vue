<template>
  <Layout>
    <Head><title>Business details — Vendor Dashboard</title></Head>
    <div class="max-w-3xl space-y-8">
      <div>
        <h1 class="text-2xl font-semibold text-[color:var(--color-ink)]">Business details</h1>
        <p class="text-[13px] text-[color:var(--color-ink-muted)] mt-1 leading-relaxed">
          Your company's legal name shows at the top of your Peptidemap page. Your returns line shows where shoppers compare you with similar vendors.
          Our team checks each change, usually within 3 business days, and it shows once approved.
        </p>
      </div>

      <p v-if="pageErrors.form" class="px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-[13px] text-amber-900">{{ pageErrors.form }}</p>

      <p v-if="!ready || !details" class="px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-[13px] text-amber-900">
        This page turns on after a pending update. Please check back soon.
      </p>
      <section v-else class="bg-white rounded-xl border border-[color:var(--color-hairline)] p-6 space-y-4">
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
    </div>
  </Layout>
</template>

<script setup>
import { computed } from 'vue'
import { Head, useForm, usePage } from '@inertiajs/vue3'
import Layout from './Layout.vue'
import { inputClass } from '@/utils/vendorReview'

const props = defineProps({
  ready: { type: Boolean, default: false },
  // { name, code, page_url }
  brand: { type: Object, required: true },
  // { legal_name, returns_summary, pending: { changes, submitted_label }, last }, or null before the update
  details: { type: Object, default: null },
})

const page = usePage()
const pageErrors = computed(() => page.props.errors || {})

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
