<template>
  <Layout>
    <Head><title>Email list · Admin — Peptidemap</title></Head>
    <div class="max-w-[1400px] mx-auto px-6 py-8 space-y-6">
      <div class="flex flex-wrap items-end justify-between gap-4 border-b border-gray-200 pb-4">
        <div>
          <div class="text-[10px] uppercase tracking-[0.14em] font-semibold text-gray-400 mb-1">Marketing</div>
          <h1 class="text-2xl font-semibold text-gray-900">Email list</h1>
          <p class="text-[12px] text-gray-500 mt-1 max-w-2xl">
            Signups from the footer, the slide-in, and the price alert boxes on compare and coupon pages. Everyone confirms by email first.
            The weekly email goes Thursdays 15:00 UTC; price alerts are checked daily at 10:00 UTC. Mail goes through SendLayer.
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <a href="/admin/subscribers/export" class="text-[12px] font-semibold border border-gray-300 rounded px-3 py-1.5 text-gray-700 hover:bg-gray-50">Export CSV</a>
          <a href="/admin/subscribers/preview" target="_blank" rel="noopener" class="text-[12px] font-semibold border border-gray-300 rounded px-3 py-1.5 text-gray-700 hover:bg-gray-50">Preview this week's email</a>
          <button v-if="canWrite" type="button" :disabled="busy" class="text-[12px] font-semibold rounded px-3 py-1.5 text-white bg-sky-700 hover:bg-sky-800 disabled:opacity-60" @click="post('/admin/subscribers/test')">Send me a test</button>
        </div>
      </div>

      <!-- Errors show in the admin layout's banner. -->
      <div v-if="flash.success" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-[13px] text-emerald-900">{{ flash.success }}</div>

      <div v-if="!ready" class="rounded border border-amber-300 bg-amber-50 px-4 py-3 text-[13px] text-amber-950">
        The email list database changes have not run on this server, so signups are saved the old way and nothing is emailed.
        Run <code class="font-mono">php artisan migrate --force</code> (2026_12_08_130000 and 130100).
      </div>
      <div v-else-if="!addressInUse" class="rounded border border-amber-300 bg-amber-50 px-4 py-3 text-[13px] text-amber-950">
        <strong>No mailing address yet.</strong> The weekly email and price alerts will not send until one is saved below. US and Canadian rules
        (CAN-SPAM, CASL) require a postal address in marketing email. Confirmation emails still send.
      </div>

      <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div v-for="card in cards" :key="card.label" class="bg-white border border-gray-200 rounded-lg p-4">
          <div class="text-[10px] uppercase tracking-wider font-semibold text-gray-500 mb-1">{{ card.label }}</div>
          <div class="text-2xl font-semibold text-gray-900 ui-mono">{{ Number(card.value || 0).toLocaleString() }}</div>
          <div class="text-[11px] text-gray-500 mt-0.5">{{ card.note }}</div>
        </div>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <!-- Mailing address -->
        <div class="bg-white border border-gray-200 rounded-lg p-4">
          <h2 class="text-[14px] font-semibold text-gray-900">Mailing address</h2>
          <p class="text-[12px] text-gray-500 mt-1">Printed at the bottom of the weekly email and price alerts. A street address or a registered PO box.</p>
          <form class="mt-3 space-y-2" @submit.prevent="saveAddress">
            <textarea v-model="addressDraft" rows="2" maxlength="300" :disabled="!canWrite" placeholder="Company name, street, city, region, postal code, country" class="w-full text-[13px] border border-gray-300 rounded px-3 py-2 disabled:bg-gray-50"></textarea>
            <div class="flex items-center gap-3">
              <button v-if="canWrite" type="submit" :disabled="busy" class="text-[12px] font-semibold rounded px-3 py-1.5 text-white bg-gray-900 hover:bg-black disabled:opacity-60">Save address</button>
              <span v-if="addressInUse && !address" class="text-[11px] text-gray-500">Using the address from the server settings.</span>
            </div>
          </form>
        </div>

        <!-- Pre-Dec 8 signups -->
        <div class="bg-white border border-gray-200 rounded-lg p-4">
          <h2 class="text-[14px] font-semibold text-gray-900">Signups from before confirmation emails</h2>
          <p class="text-[12px] text-gray-500 mt-1">
            <strong class="text-gray-800">{{ Number(counts.legacy || 0).toLocaleString() }}</strong>
            {{ counts.legacy === 1 ? 'address' : 'addresses' }} signed up before Dec 8 and {{ counts.legacy === 1 ? 'has' : 'have' }} never been asked to confirm.
            They get no email until they do. This sends them the "confirm your email" message, {{ legacyBatch }} per click.
          </p>
          <button
            v-if="canWrite && ready && counts.legacy > 0"
            type="button"
            :disabled="busy"
            class="mt-3 text-[12px] font-semibold rounded px-3 py-1.5 text-white bg-sky-700 hover:bg-sky-800 disabled:opacity-60"
            @click="confirmLegacy"
          >Send confirmation to the next {{ Math.min(legacyBatch, counts.legacy) }}</button>
        </div>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="bg-white border border-gray-200 rounded-lg overflow-hidden">
          <div class="px-4 py-3 border-b border-gray-100 text-[13px] font-semibold text-gray-900">Where signups come from</div>
          <table class="w-full text-[13px]">
            <tbody>
              <tr v-for="row in sources" :key="row.source" class="border-b border-gray-50">
                <td class="px-4 py-2 text-gray-700">{{ sourceLabel(row.source) }}</td>
                <td class="px-4 py-2 text-right ui-mono">{{ row.total.toLocaleString() }}</td>
              </tr>
              <tr v-if="!sources.length"><td class="px-4 py-3 text-gray-500">No signups yet.</td></tr>
            </tbody>
          </table>
        </div>
        <div class="bg-white border border-gray-200 rounded-lg overflow-hidden">
          <div class="px-4 py-3 border-b border-gray-100 text-[13px] font-semibold text-gray-900">Most-watched price alerts</div>
          <table class="w-full text-[13px]">
            <tbody>
              <tr v-for="row in topAlerts" :key="row.kind + row.url" class="border-b border-gray-50">
                <td class="px-4 py-2">
                  <a :href="row.url" target="_blank" class="text-gray-900 hover:text-sky-700 hover:underline">{{ row.name }}</a>
                  <span class="ml-2 text-[10px] uppercase tracking-wider text-gray-400">{{ row.kind === 'compound' ? 'compound' : 'vendor' }}</span>
                </td>
                <td class="px-4 py-2 text-right ui-mono">{{ row.total.toLocaleString() }}</td>
              </tr>
              <tr v-if="!topAlerts.length"><td class="px-4 py-3 text-gray-500">No confirmed alerts yet.</td></tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="bg-white border border-gray-200 rounded-lg overflow-x-auto">
        <div class="px-4 py-3 border-b border-gray-100 text-[13px] font-semibold text-gray-900">Latest {{ recent.length }} signups</div>
        <table class="w-full text-[13px]">
          <thead class="bg-gray-50 border-b border-gray-200">
            <tr class="text-left text-[10px] uppercase tracking-wider text-gray-500 font-semibold">
              <th class="px-3 py-2.5">Email</th>
              <th class="px-3 py-2.5">Status</th>
              <th class="px-3 py-2.5">Weekly</th>
              <th class="px-3 py-2.5 text-right">Alerts</th>
              <th class="px-3 py-2.5">Source</th>
              <th class="px-3 py-2.5">Page</th>
              <th class="px-3 py-2.5">Signed up</th>
              <th class="px-3 py-2.5"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in recent" :key="r.id" class="border-b border-gray-100 hover:bg-gray-50">
              <td class="px-3 py-2 font-medium text-gray-900">{{ r.email }}</td>
              <td class="px-3 py-2"><span :class="statusClass(r.status)">{{ r.status }}</span></td>
              <td class="px-3 py-2 text-gray-600">{{ r.weekly === null ? '—' : (r.weekly ? 'yes' : 'no') }}</td>
              <td class="px-3 py-2 text-right ui-mono">{{ r.alerts }}</td>
              <td class="px-3 py-2 text-gray-600">{{ sourceLabel(r.source) }}</td>
              <td class="px-3 py-2 text-gray-500 max-w-[220px] truncate" :title="r.page || ''">{{ r.page || '—' }}</td>
              <td class="px-3 py-2 text-gray-500 whitespace-nowrap">{{ r.signed_up }}</td>
              <td class="px-3 py-2 text-right">
                <button v-if="canWrite" type="button" class="text-[11px] font-semibold text-red-700 hover:text-red-900" @click="remove(r)">Delete</button>
              </td>
            </tr>
            <tr v-if="!recent.length"><td colspan="8" class="px-3 py-4 text-gray-500">No signups yet.</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </Layout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import Layout from '../Layout.vue'

const props = defineProps({
  ready: { type: Boolean, default: false },
  counts: { type: Object, default: () => ({}) },
  sources: { type: Array, default: () => [] },
  topAlerts: { type: Array, default: () => [] },
  recent: { type: Array, default: () => [] },
  address: { type: String, default: '' },
  addressInUse: { type: String, default: null },
  canWrite: { type: Boolean, default: false },
  legacyBatch: { type: Number, default: 50 },
})

const page = usePage()
const flash = computed(() => page.props.flash || {})
const busy = ref(false)
const addressDraft = ref(props.address || '')

const cards = computed(() => [
  { label: 'Confirmed', value: props.counts.confirmed, note: 'can be emailed' },
  { label: 'Get the weekly email', value: props.counts.weekly, note: 'confirmed and opted in' },
  { label: 'Price alerts on', value: props.counts.alerts, note: 'compounds and vendors watched' },
  { label: 'Signed up, last 7 days', value: props.counts.last_7_days, note: `${Number(props.counts.total || 0).toLocaleString()} addresses in total` },
  { label: 'Awaiting confirmation', value: props.counts.pending, note: 'sent the confirm email' },
  { label: 'Not asked yet', value: props.counts.legacy, note: 'signed up before Dec 8' },
  { label: 'Unsubscribed', value: props.counts.unsubscribed, note: 'never emailed again' },
])

const SOURCES = {
  footer: 'Footer form',
  slide_in: 'Slide-in',
  coming_soon: 'Coming-soon page',
  compare: 'Compare page alert',
  coupon: 'Coupon page alert',
  other: 'Other',
}
function sourceLabel(source) {
  return SOURCES[source] || source || '—'
}

function statusClass(status) {
  const base = 'inline-block text-[11px] font-semibold px-2 py-0.5 rounded'
  if (status === 'confirmed') return `${base} bg-sky-50 text-sky-800`
  if (status === 'awaiting confirmation') return `${base} bg-amber-50 text-amber-800`
  if (status === 'unsubscribed') return `${base} bg-gray-100 text-gray-500`
  return `${base} bg-gray-50 text-gray-600`
}

function post(url, data = {}) {
  if (busy.value) return
  busy.value = true
  router.post(url, data, { preserveScroll: true, onFinish: () => { busy.value = false } })
}

function saveAddress() {
  post('/admin/subscribers/address', { address: addressDraft.value })
}

function confirmLegacy() {
  const n = Math.min(props.legacyBatch, props.counts.legacy || 0)
  if (!window.confirm(`Send the "confirm your email" message to ${n} people who signed up before Dec 8?`)) return
  post('/admin/subscribers/confirm-legacy')
}

function remove(row) {
  if (!window.confirm(`Delete ${row.email} and any price alerts? This cannot be undone.`)) return
  router.delete(`/admin/subscribers/${row.id}`, { preserveScroll: true })
}
</script>
