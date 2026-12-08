<template>
  <Layout>
    <Head><title>Location — Vendor Dashboard</title></Head>
    <div class="max-w-3xl space-y-8">
      <div>
        <h1 class="text-2xl font-semibold text-[color:var(--color-ink)]">Location</h1>
        <p class="text-[13px] text-[color:var(--color-ink-muted)] mt-1 leading-relaxed">
          Your city and state or region show on your coupon page next to where you ship, for example "Ships from Austin, Texas".
          Our team checks each change, usually within 3 business days, and it shows once approved.
        </p>
        <p v-if="location?.country" class="text-[13px] text-[color:var(--color-ink-muted)] mt-2">
          Your country is {{ location.country }}. To change it,
          <Link href="/vendor/profile" class="font-semibold text-[color:var(--color-accent-700)] hover:underline">edit your profile</Link>.
        </p>
      </div>

      <p v-if="pageErrors.form" class="px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-[13px] text-amber-900">{{ pageErrors.form }}</p>

      <p v-if="!ready || !location" class="px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-[13px] text-amber-900">
        This page turns on after a pending update. Please check back soon.
      </p>
      <section v-else class="bg-white rounded-xl border border-[color:var(--color-hairline)] p-6 space-y-4">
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
    </div>
  </Layout>
</template>

<script setup>
import { computed } from 'vue'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import Layout from './Layout.vue'
import { inputClass } from '@/utils/vendorReview'

const props = defineProps({
  ready: { type: Boolean, default: false },
  // { name, code, page_url }
  brand: { type: Object, required: true },
  // { city, region, country, pending, last }
  location: { type: Object, default: null },
})

const page = usePage()
const pageErrors = computed(() => page.props.errors || {})

function placeLine(city, region) {
  const parts = [city, region].filter(Boolean)
  return parts.length ? parts.join(', ') : 'not set'
}

const locationForm = useForm({
  city: props.location?.pending?.city ?? props.location?.city ?? '',
  region: props.location?.pending?.region ?? props.location?.region ?? '',
})

function submitLocation() {
  locationForm.post('/vendor/coupon-page/location', { preserveScroll: true })
}
</script>
