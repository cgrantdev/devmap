<template>
  <VendorLayout>
    <Head><title>Certifications — Vendor Dashboard</title></Head>
    <div class="max-w-3xl mx-auto px-6 py-8 space-y-6">
      <div class="border-b border-slate-200 pb-4">
        <h1 class="text-2xl font-semibold text-slate-900">Certifications & Testing</h1>
        <p class="text-[13px] text-slate-600 mt-1">
          Submit proof of cGMP-compliant manufacturing or independent lab-testing to earn a cGMP (vendor-reported) or 7+ Tested badge on your storefront + product cards. Approved by our team within 3 business days.
        </p>
      </div>

      <!-- Shown here because this page uses the public layout, which has no flash notice. -->
      <p v-if="$page.props.flash?.success" role="status" class="px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-[13px] text-emerald-900">{{ $page.props.flash.success }}</p>

      <div v-for="[type, label] in Object.entries(availableTypes)" :key="type" class="bg-white border border-slate-200 rounded-lg p-5">
        <div class="flex items-baseline justify-between gap-3 flex-wrap">
          <h2 class="text-lg font-semibold text-slate-900">{{ label }}</h2>
          <span v-if="claims[type]" :class="statusPill(claims[type].status).cls">● {{ claims[type].status }}</span>
        </div>

        <div v-if="claims[type]?.status === 'approved'" class="mt-2 text-[13px] text-emerald-700">
          Approved on {{ formatDate(claims[type].verified_at) }}. The badge is now live on your storefront.
        </div>
        <div v-else-if="claims[type]?.status === 'pending'" class="mt-2 text-[13px] text-amber-800">
          Submitted {{ formatDate(claims[type].submitted_at) }} — under review.
        </div>
        <div v-else-if="claims[type]?.status === 'rejected'" class="mt-2 text-[13px] text-red-800">
          Rejected. Reviewer note: <em>"{{ claims[type].admin_notes }}"</em>
          Fix the issue and resubmit below — it will replace the previous submission.
        </div>

        <!-- Upload form (hidden when approved) -->
        <form v-if="!claims[type] || claims[type].status !== 'approved'" @submit.prevent="submit(type)" class="mt-4 pt-4 border-t border-slate-100 space-y-3">
          <div>
            <label class="block text-[12px] font-semibold text-slate-700 mb-1">Supporting document</label>
            <input :ref="el => (fileRefs[type] = el)" type="file" accept="application/pdf,image/png,image/jpeg,image/webp" @change="pickFile(type, $event)" class="block w-full text-sm text-slate-700 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-slate-700 file:text-white hover:file:bg-slate-600 file:cursor-pointer cursor-pointer" />
            <p class="mt-1 text-[11px] text-slate-500">PDF, PNG, JPG, or WebP · up to {{ maxMb }} MB. Facility audit, cert, or batch COAs.</p>
            <p v-if="forms[type].errors.document || forms[type].errors.type" role="alert" class="mt-1 text-[12px] text-red-600">{{ forms[type].errors.document || forms[type].errors.type }}</p>
          </div>
          <div>
            <label class="block text-[12px] font-semibold text-slate-700 mb-1">Notes for the reviewer (optional)</label>
            <textarea v-model="forms[type].notes" rows="3" maxlength="2000" placeholder="Anything the reviewer should know…" class="w-full text-[13px] border border-slate-200 rounded p-2 focus:outline-none focus:border-slate-400"></textarea>
            <p v-if="forms[type].errors.notes" role="alert" class="mt-1 text-[12px] text-red-600">{{ forms[type].errors.notes }}</p>
          </div>
          <div class="flex items-center justify-end">
            <button type="submit" :disabled="forms[type].processing" class="text-[13px] font-semibold text-white bg-slate-800 hover:bg-slate-900 px-4 py-2 rounded disabled:opacity-60 disabled:cursor-wait">{{ forms[type].processing ? 'Uploading…' : 'Submit for review →' }}</button>
          </div>
        </form>
      </div>
    </div>
  </VendorLayout>
</template>

<script setup>
import { reactive } from 'vue'
import { Head, useForm, usePage } from '@inertiajs/vue3'
import VendorLayout from '@/Pages/Layouts/ModernLayout.vue'

const props = defineProps({
  brand: Object,
  claims: Object,
  availableTypes: Object,
  // CertificationsController::MAX_DOCUMENT_KB, under nginx's 5 MB body limit.
  maxDocumentKb: { type: Number, default: 4608 },
})
const page = usePage()
const fileRefs = reactive({})
const maxBytes = props.maxDocumentKb * 1024
const maxMb = Math.round(props.maxDocumentKb / 102.4) / 10
const tooBig = `The document can be up to ${maxMb} MB.`

// One form per badge type, so errors and the uploading state stay on the
// card that sent them.
const forms = Object.fromEntries(
  Object.keys(props.availableTypes || {}).map((type) => [type, useForm({ type, document: null, notes: '' })])
)

function statusPill(s) {
  const map = {
    pending:  'text-[10px] uppercase tracking-wider font-bold text-amber-800 bg-amber-100 px-2 py-0.5 rounded-full',
    approved: 'text-[10px] uppercase tracking-wider font-bold text-emerald-800 bg-emerald-100 px-2 py-0.5 rounded-full',
    rejected: 'text-[10px] uppercase tracking-wider font-bold text-red-800 bg-red-100 px-2 py-0.5 rounded-full',
  }
  return { cls: map[s] || map.pending }
}
function formatDate(iso) {
  if (!iso) return ''
  return new Date(iso).toLocaleDateString([], { month: 'short', day: 'numeric', year: 'numeric' })
}
function pickFile(type, event) {
  const form = forms[type]
  form.document = event.target.files?.[0] || null
  form.clearErrors('document')
  if (form.document && form.document.size > maxBytes) form.setError('document', tooBig)
}

function submit(type) {
  const form = forms[type]
  if (!form.document) {
    form.setError('document', 'Choose the document to upload.')
    return
  }
  // nginx would answer a bigger file with its own error page, so stop it here.
  if (form.document.size > maxBytes) {
    form.setError('document', tooBig)
    return
  }
  form
    .transform((data) => ({ ...data, _token: page.props.csrf_token }))
    .post('/vendor/certifications', {
      forceFormData: true,
      // Stay put on a validation error so the message shows by this form;
      // on success go to the top, where the confirmation is.
      preserveScroll: 'errors',
      onSuccess: () => {
        form.reset()
        if (fileRefs[type]) fileRefs[type].value = ''
      },
    })
}
</script>
