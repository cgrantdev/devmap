<template>
  <Layout>
    <Head><title>Affiliates · Admin · Peptidemap</title></Head>
    <div class="max-w-[1400px] mx-auto px-6 py-8 space-y-6">
      <div class="flex flex-wrap items-end justify-between gap-4 border-b border-gray-200 pb-4">
        <div>
          <h1 class="text-2xl font-semibold text-gray-900">Affiliates</h1>
          <p class="text-[12px] text-gray-500 mt-1">
            <template v-if="!configured">GoAffPro is not connected.</template>
            <template v-else-if="last_synced">Synced {{ last_synced }}.</template>
            <template v-else>Not synced yet.</template>
          </p>
        </div>
        <div class="flex items-center gap-3">
          <select v-if="tab !== 'overview'" v-model="storeFilter" @change="go({ store: storeFilter, page: null })" class="text-[12px] border border-gray-200 rounded px-2 py-1.5 max-w-[220px]">
            <option :value="null">All stores</option>
            <option v-for="s in store_options" :key="s.id" :value="s.id">{{ s.label }}</option>
          </select>
          <select v-model="days" @change="go({ days, page: null })" class="text-[12px] border border-gray-200 rounded px-2 py-1.5">
            <option v-for="d in windows" :key="d" :value="d">Last {{ d }} days</option>
          </select>
          <button v-if="configured" @click="keyOpen = true" class="text-[12px] font-semibold text-gray-600 hover:text-gray-900 border border-gray-200 px-3 py-1.5 rounded">
            Key
          </button>
          <button v-if="configured" @click="syncAll" :disabled="busy" class="text-[12px] font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 px-3 py-1.5 rounded">
            Sync all
          </button>
        </div>
      </div>

      <form v-if="!configured" @submit.prevent="saveKey" class="bg-white border border-gray-200 rounded-lg p-4 space-y-3 max-w-xl">
        <div>
          <label for="goaffpro-key" class="block text-[13px] font-semibold text-gray-900">GoAffPro API key</label>
          <p class="text-[12px] text-gray-500 mt-0.5">Create one in your GoAffPro affiliate dashboard under Settings.</p>
        </div>
        <div class="flex gap-2">
          <input id="goaffpro-key" v-model="apiKey" type="password" autocomplete="off" placeholder="Paste API key" class="flex-1 h-9 text-[13px] border border-gray-200 rounded px-2 ui-mono" />
          <button type="submit" :disabled="busy || !apiKey" class="text-[12px] font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 px-4 rounded">Connect</button>
        </div>
      </form>

      <nav class="flex gap-1 border-b border-gray-200">
        <button
          v-for="t in tabs"
          :key="t.id"
          @click="go({ tab: t.id, page: null })"
          class="px-3 py-2 text-[13px] font-semibold border-b-2 -mb-px"
          :class="tab === t.id ? 'border-indigo-600 text-indigo-700' : 'border-transparent text-gray-500 hover:text-gray-900'"
        >{{ t.label }}</button>
      </nav>

      <!-- Overview -->
      <template v-if="tab === 'overview' && overview">
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
          <div class="bg-white border border-gray-200 rounded-lg p-4">
            <div :class="label">Commission</div>
            <div class="text-2xl font-semibold text-emerald-700 ui-mono">{{ money(main.commission, main.currency) }}</div>
            <div v-for="m in others" :key="m.currency" class="text-[11px] text-gray-500 ui-mono">{{ money(m.commission, m.currency) }}</div>
          </div>
          <div class="bg-white border border-gray-200 rounded-lg p-4">
            <div :class="label">Sales</div>
            <div class="text-2xl font-semibold text-gray-900 ui-mono">{{ money(main.sales, main.currency) }}</div>
            <div class="text-[11px] text-gray-500 mt-0.5">{{ num(overview.totals.orders) }} orders</div>
          </div>
          <div class="bg-white border border-gray-200 rounded-lg p-4">
            <div :class="label">Paid out</div>
            <div class="text-2xl font-semibold text-gray-900 ui-mono">{{ money(main.paid, main.currency) }}</div>
            <div class="text-[11px] text-gray-500 mt-0.5">{{ money(main.owed, main.currency) }} owed, all time</div>
          </div>
          <div class="bg-white border border-gray-200 rounded-lg p-4">
            <div :class="label">Visits they logged</div>
            <div class="text-2xl font-semibold text-gray-900 ui-mono">{{ num(overview.totals.visits) }}</div>
            <div class="text-[11px] text-gray-500 mt-0.5">{{ num(overview.totals.our_clicks) }} clicks we sent</div>
          </div>
          <div class="bg-white border border-gray-200 rounded-lg p-4">
            <div :class="label">Stores</div>
            <div class="text-2xl font-semibold text-gray-900 ui-mono">{{ overview.totals.stores }}</div>
            <div class="text-[11px] mt-0.5" :class="overview.totals.stores_unlinked ? 'text-amber-700' : 'text-gray-500'">
              {{ overview.totals.stores_unlinked }} not matched to a vendor
            </div>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
          <input v-model="search" type="search" aria-label="Find a vendor" placeholder="Find a vendor" class="h-8 w-full sm:w-64 text-[12px] border border-gray-200 rounded px-2" />
          <label class="inline-flex items-center gap-2 text-[12px] text-gray-700">
            <input v-model="withOrders" type="checkbox" class="rounded border-gray-300" />
            With orders only
          </label>
          <span v-if="rows.length !== overview.rows.length" class="text-[12px] text-gray-500">{{ rows.length }} of {{ overview.rows.length }}</span>
        </div>

        <div class="bg-white border border-gray-200 rounded-lg overflow-x-auto">
          <table class="w-full text-[13px] min-w-[1000px]">
            <thead class="bg-gray-50 border-b border-gray-200">
              <tr :class="headRow">
                <SortHead label="Vendor" column="name" :sort="sort" :dir="dir" @sort="sortBy" />
                <th class="px-3 py-2.5">Program</th>
                <SortHead label="Our clicks" column="our_clicks" right :sort="sort" :dir="dir" @sort="sortBy" />
                <SortHead label="Their visits" column="visits" right :sort="sort" :dir="dir" @sort="sortBy" />
                <SortHead label="Orders" column="orders" right :sort="sort" :dir="dir" @sort="sortBy" />
                <SortHead label="Sales" column="sales" right :sort="sort" :dir="dir" @sort="sortBy" />
                <SortHead label="Commission" column="commission" right :sort="sort" :dir="dir" @sort="sortBy" />
                <SortHead label="Owed" column="owed" right :sort="sort" :dir="dir" @sort="sortBy" />
                <th class="px-3 py-2.5">Synced</th>
                <th class="px-3 py-2.5"></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="r in rows" :key="r.key" class="border-b border-gray-100 hover:bg-gray-50">
                <td class="px-3 py-2">
                  <a v-if="r.slug" :href="`/brand/${r.slug}`" target="_blank" class="font-semibold text-gray-900 hover:text-indigo-700 hover:underline">{{ r.name }}</a>
                  <span v-else class="font-semibold text-gray-900">{{ r.name }}</span>
                  <div v-if="r.store_id && !r.linked" class="text-[11px] text-amber-700">No vendor matched</div>
                  <div v-if="r.sync_error" class="text-[11px] text-red-700 max-w-[280px] truncate" :title="r.sync_error">{{ r.sync_error }}</div>
                  <div v-if="r.orders_in_totals !== null && r.orders_in_totals !== undefined && r.orders_in_totals !== r.orders_ever" class="text-[11px] text-amber-700">
                    Their totals count {{ r.orders_in_totals }} of {{ r.orders_ever }} orders
                  </div>
                </td>
                <td class="px-3 py-2 whitespace-nowrap">
                  <span :class="pill(r.platform)">{{ r.platform }}</span>
                  <span v-if="r.commission_rate_pct" class="ml-2 text-[10px] text-gray-500">{{ r.commission_rate_pct }}%</span>
                  <span v-if="r.status && r.status !== 'approved'" class="ml-2 text-[10px] text-amber-700">{{ r.status }}</span>
                </td>
                <td class="px-3 py-2 text-right ui-mono">{{ num(r.our_clicks) }}</td>
                <template v-if="r.store_id">
                  <td class="px-3 py-2 text-right ui-mono">{{ num(r.visits) }}</td>
                  <td class="px-3 py-2 text-right ui-mono">{{ num(r.orders) }}</td>
                  <td class="px-3 py-2 text-right ui-mono">{{ money(r.sales, r.currency) }}</td>
                  <td class="px-3 py-2 text-right ui-mono text-emerald-700">{{ money(r.commission, r.currency) }}</td>
                  <td class="px-3 py-2 text-right ui-mono text-amber-700">{{ r.owed === null ? '' : money(r.owed, r.currency) }}</td>
                  <td class="px-3 py-2 text-[11px] whitespace-nowrap" :class="r.stale ? 'text-amber-700' : 'text-gray-600'">{{ r.synced || 'never' }}</td>
                </template>
                <td v-else colspan="6" class="px-3 py-2 text-[11px] text-gray-400">
                  Est. {{ money(r.our_est_commission, 'USD') }} from our clicks
                </td>
                <td class="px-3 py-2 text-right whitespace-nowrap">
                  <template v-if="r.store_id">
                    <button @click="go({ tab: 'orders', store: r.store_id, page: null })" :class="action">Orders</button>
                    <button @click="openStore(r)" class="ml-3" :class="action">Vendor</button>
                    <button v-if="configured" @click="syncStore(r)" :disabled="busy" class="ml-3 text-[11px] font-semibold text-emerald-700 hover:text-emerald-900 disabled:opacity-50">Sync</button>
                  </template>
                  <button v-else-if="r.has_settings" @click="openVendor(r)" :class="action">Edit</button>
                </td>
              </tr>
              <tr v-if="!rows.length">
                <td colspan="10" class="px-3 py-8 text-center text-[13px] text-gray-500">{{ overview.rows.length ? 'No vendors match.' : 'Nothing here yet.' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>

      <!-- Orders -->
      <div v-if="tab === 'orders' && orders" class="bg-white border border-gray-200 rounded-lg overflow-x-auto">
        <table class="w-full text-[13px] min-w-[760px]">
          <thead class="bg-gray-50 border-b border-gray-200">
            <tr :class="headRow">
              <SortHead label="Date" column="date" :sort="sort" :dir="dir" @sort="sortBy" />
              <th class="px-3 py-2.5">Vendor</th>
              <th class="px-3 py-2.5">Order</th>
              <SortHead label="Total" column="total" right :sort="sort" :dir="dir" @sort="sortBy" />
              <SortHead label="Commission" column="commission" right :sort="sort" :dir="dir" @sort="sortBy" />
              <th class="px-3 py-2.5">Sub ID</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="o in orders.data" :key="o.id" class="border-b border-gray-100 hover:bg-gray-50">
              <td class="px-3 py-2 whitespace-nowrap text-gray-600">{{ when(o.at) }}</td>
              <td class="px-3 py-2 font-semibold text-gray-900">{{ o.vendor }}</td>
              <td class="px-3 py-2 ui-mono">{{ o.number }}</td>
              <td class="px-3 py-2 text-right ui-mono">{{ money(o.total, o.currency) }}</td>
              <td class="px-3 py-2 text-right ui-mono text-emerald-700">{{ money(o.commission, o.currency) }}</td>
              <td class="px-3 py-2 ui-mono text-gray-500">{{ o.sub_id }}</td>
            </tr>
            <tr v-if="!orders.data.length"><td colspan="6" :class="empty">No orders in this window.</td></tr>
          </tbody>
        </table>
      </div>

      <!-- Traffic -->
      <div v-if="tab === 'traffic' && traffic" class="bg-white border border-gray-200 rounded-lg overflow-x-auto">
        <table class="w-full text-[13px] min-w-[760px]">
          <thead class="bg-gray-50 border-b border-gray-200">
            <tr :class="headRow">
              <SortHead label="Date" column="date" :sort="sort" :dir="dir" @sort="sortBy" />
              <th class="px-3 py-2.5">Vendor</th>
              <th class="px-3 py-2.5">Landed on</th>
              <th class="px-3 py-2.5">Order</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="v in traffic.data" :key="v.id" class="border-b border-gray-100 hover:bg-gray-50">
              <td class="px-3 py-2 whitespace-nowrap text-gray-600">{{ when(v.at) }}</td>
              <td class="px-3 py-2 font-semibold text-gray-900">{{ v.vendor }}</td>
              <td class="px-3 py-2 text-gray-700 max-w-[560px] truncate" :title="v.landing_url">{{ v.landing_url }}</td>
              <td class="px-3 py-2 ui-mono text-emerald-700">{{ v.order }}</td>
            </tr>
            <tr v-if="!traffic.data.length"><td colspan="4" :class="empty">No visits in this window.</td></tr>
          </tbody>
        </table>
      </div>

      <!-- Payouts -->
      <div v-if="tab === 'payouts' && payouts" class="bg-white border border-gray-200 rounded-lg overflow-x-auto">
        <table class="w-full text-[13px] min-w-[560px]">
          <thead class="bg-gray-50 border-b border-gray-200">
            <tr :class="headRow">
              <SortHead label="Date" column="date" :sort="sort" :dir="dir" @sort="sortBy" />
              <th class="px-3 py-2.5">Vendor</th>
              <SortHead label="Amount" column="amount" right :sort="sort" :dir="dir" @sort="sortBy" />
              <th class="px-3 py-2.5">Paid by</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="p in payouts.data" :key="p.id" class="border-b border-gray-100 hover:bg-gray-50">
              <td class="px-3 py-2 whitespace-nowrap text-gray-600">{{ when(p.at) }}</td>
              <td class="px-3 py-2 font-semibold text-gray-900">{{ p.vendor }}</td>
              <td class="px-3 py-2 text-right ui-mono text-emerald-700">{{ money(p.amount, p.currency) }}</td>
              <td class="px-3 py-2 text-gray-600">{{ p.payment_method }}</td>
            </tr>
            <tr v-if="!payouts.data.length"><td colspan="4" :class="empty">No payouts in this window.</td></tr>
          </tbody>
        </table>
      </div>

      <div v-if="list && list.last_page > 1" class="flex items-center justify-between text-[12px] text-gray-600">
        <span>{{ num(list.from) }} to {{ num(list.to) }} of {{ num(list.total) }}</span>
        <div class="flex gap-2">
          <button :disabled="list.current_page <= 1" @click="go({ page: list.current_page - 1 })" class="px-3 py-1.5 border border-gray-200 rounded disabled:opacity-40">Previous</button>
          <button :disabled="list.current_page >= list.last_page" @click="go({ page: list.current_page + 1 })" class="px-3 py-1.5 border border-gray-200 rounded disabled:opacity-40">Next</button>
        </div>
      </div>
    </div>

    <!-- GoAffPro key: replace or remove -->
    <div v-if="keyOpen" class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4" @click.self="keyOpen = false">
      <form @submit.prevent="saveKey" class="bg-white rounded-lg shadow-xl max-w-md w-full p-5 space-y-4">
        <div>
          <h2 class="text-lg font-semibold text-gray-900">GoAffPro API key</h2>
          <p class="text-[12px] text-gray-500">
            {{ key_source === 'page' ? 'A key is saved. It is never shown again.' : 'A key is set on the server.' }}
          </p>
        </div>
        <div>
          <label for="goaffpro-key-new" class="block text-[11px] font-semibold text-gray-700 mb-1">New key</label>
          <input id="goaffpro-key-new" v-model="apiKey" type="password" autocomplete="off" placeholder="Paste API key" class="w-full h-9 text-[13px] border border-gray-200 rounded px-2 ui-mono" />
        </div>
        <div class="flex items-center justify-between gap-2 pt-2">
          <button v-if="key_source === 'page'" type="button" @click="removeKey" :disabled="busy" class="text-[12px] font-semibold text-red-700 hover:text-red-900 disabled:opacity-50">Remove key</button>
          <span v-else></span>
          <div class="flex gap-2">
            <button type="button" @click="keyOpen = false" class="text-[12px] px-3 py-1.5 text-gray-600 hover:text-gray-900">Cancel</button>
            <button type="submit" :disabled="busy || !apiKey" class="text-[12px] font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 px-4 py-1.5 rounded">Save</button>
          </div>
        </div>
      </form>
    </div>

    <!-- Store: which vendor it belongs to -->
    <div v-if="storeRow" class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4" @click.self="storeRow = null">
      <div class="bg-white rounded-lg shadow-xl max-w-md w-full p-5 space-y-4">
        <div>
          <h2 class="text-lg font-semibold text-gray-900">{{ storeRow.store_name || storeRow.name }}</h2>
          <p v-if="storeRow.website" class="text-[12px] text-gray-500">{{ storeRow.website }}</p>
        </div>
        <div>
          <label class="block text-[11px] font-semibold text-gray-700 mb-1">Vendor</label>
          <select v-model="storeBrand" class="w-full h-9 text-[13px] border border-gray-200 rounded px-2">
            <option :value="null">None</option>
            <option v-for="b in overview.brand_options" :key="b.id" :value="b.id">{{ b.name }}</option>
          </select>
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <button @click="storeRow = null" class="text-[12px] px-3 py-1.5 text-gray-600 hover:text-gray-900">Cancel</button>
          <button @click="saveStore" :disabled="busy" class="text-[12px] font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 px-4 py-1.5 rounded">Save</button>
        </div>
      </div>
    </div>

    <!-- Vendor with no feed: program label and rate -->
    <div v-if="vendorRow" class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4" @click.self="vendorRow = null">
      <div class="bg-white rounded-lg shadow-xl max-w-md w-full p-5 space-y-4">
        <h2 class="text-lg font-semibold text-gray-900">{{ vendorRow.name }}</h2>
        <div>
          <label class="block text-[11px] font-semibold text-gray-700 mb-1">Program</label>
          <select v-model="vendorForm.affiliate_platform" class="w-full h-9 text-[13px] border border-gray-200 rounded px-2">
            <option v-for="p in platforms" :key="p" :value="p">{{ p }}</option>
          </select>
        </div>
        <div>
          <label class="block text-[11px] font-semibold text-gray-700 mb-1">Commission rate %</label>
          <input v-model.number="vendorForm.commission_rate_pct" type="number" min="0" max="100" step="0.5" class="w-full h-9 text-[13px] border border-gray-200 rounded px-2 ui-mono" placeholder="15" />
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <button @click="vendorRow = null" class="text-[12px] px-3 py-1.5 text-gray-600 hover:text-gray-900">Cancel</button>
          <button @click="saveVendor" :disabled="busy" class="text-[12px] font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 px-4 py-1.5 rounded">Save</button>
        </div>
      </div>
    </div>
  </Layout>
</template>

<script setup>
import { computed, reactive, ref } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import Layout from '../Layout.vue'
import SortHead from './SortHead.vue'

const props = defineProps({
  tab: String,
  window_days: Number,
  windows: Array,
  store_filter: Number,
  sort: String,
  dir: String,
  configured: Boolean,
  key_source: String,
  last_synced: String,
  platforms: Array,
  store_options: Array,
  overview: Object,
  orders: Object,
  traffic: Object,
  payouts: Object,
})

const tabs = [
  { id: 'overview', label: 'Overview' },
  { id: 'orders', label: 'Orders' },
  { id: 'traffic', label: 'Traffic' },
  { id: 'payouts', label: 'Payouts' },
]

const label = 'text-[10px] uppercase tracking-wider font-semibold text-gray-500 mb-1'
const headRow = 'text-left text-[10px] uppercase tracking-wider text-gray-500 font-semibold'
const action = 'text-[11px] font-semibold text-indigo-700 hover:text-indigo-900'
const empty = 'px-3 py-8 text-center text-[13px] text-gray-500'

const days = ref(props.window_days)
const storeFilter = ref(props.store_filter ?? null)
const busy = ref(false)

// The list on screen, for the pager.
const list = computed(() => ({ orders: props.orders, traffic: props.traffic, payouts: props.payouts })[props.tab] || null)

// Money is shown per currency. The biggest earner leads.
const blank = { currency: 'USD', sales: 0, commission: 0, paid: 0, owed: 0 }
const main = computed(() => props.overview?.money?.[0] || blank)
const others = computed(() => (props.overview?.money || []).slice(1))

// Overview filters. They narrow the rows already on the page.
const search = ref('')
const withOrders = ref(false)
const rows = computed(() => {
  const q = search.value.trim().toLowerCase()
  return (props.overview?.rows || []).filter((r) => {
    if (withOrders.value && !(r.orders > 0)) return false
    return !q || `${r.name} ${r.store_name || ''}`.toLowerCase().includes(q)
  })
})

function go(change) {
  const query = { tab: props.tab, days: days.value, store: storeFilter.value, sort: props.sort, dir: props.dir, ...change }
  if (query.tab === 'overview') query.store = null
  // Each tab has its own columns, so a sort does not carry across tabs.
  if (query.tab !== props.tab) {
    query.sort = null
    query.dir = null
  }
  storeFilter.value = query.store ?? null
  Object.keys(query).forEach((k) => (query[k] === null || query[k] === undefined) && delete query[k])
  router.get('/admin/affiliates', query, { preserveScroll: true, preserveState: true })
}

// First click: biggest first (A to Z for names). Second click flips it.
function sortBy(column) {
  const first = column === 'name' ? 'asc' : 'desc'
  const dir = props.sort === column ? (props.dir === 'asc' ? 'desc' : 'asc') : first
  go({ sort: column, dir, page: null })
}

function post(url, data = {}, done = () => {}) {
  busy.value = true
  router.post(url, { ...data, _token: usePage().props.csrf_token }, {
    preserveScroll: true,
    onSuccess: done,
    onFinish: () => { busy.value = false },
  })
}

// The key leaves this page once, on save, and is wiped from the field.
const apiKey = ref('')
const keyOpen = ref(false)
function saveKey() {
  const key = apiKey.value
  apiKey.value = ''
  post('/admin/affiliates/key', { api_key: key }, () => { keyOpen.value = false })
}
function removeKey() {
  busy.value = true
  router.delete('/admin/affiliates/key', {
    data: { _token: usePage().props.csrf_token },
    preserveScroll: true,
    onSuccess: () => { keyOpen.value = false },
    onFinish: () => { busy.value = false },
  })
}

function syncAll() { post('/admin/affiliates/sync') }
function syncStore(r) { post(`/admin/affiliates/stores/${r.store_id}/sync`) }

const storeRow = ref(null)
const storeBrand = ref(null)
function openStore(r) {
  storeRow.value = r
  storeBrand.value = r.brand_id
}
function saveStore() {
  post(`/admin/affiliates/stores/${storeRow.value.store_id}/link`, { brand_id: storeBrand.value }, () => { storeRow.value = null })
}

const vendorRow = ref(null)
const vendorForm = reactive({ affiliate_platform: 'none', commission_rate_pct: null })
function openVendor(r) {
  vendorRow.value = r
  vendorForm.affiliate_platform = r.platform || 'none'
  vendorForm.commission_rate_pct = r.commission_rate_pct || null
}
function saveVendor() {
  post(`/admin/affiliates/vendors/${vendorRow.value.brand_id}/config`, { ...vendorForm }, () => { vendorRow.value = null })
}

function num(n) {
  return Number(n || 0).toLocaleString()
}

function money(amount, currency) {
  if (amount === null || amount === undefined) return ''
  try {
    return new Intl.NumberFormat(undefined, { style: 'currency', currency: currency || 'USD' }).format(amount)
  } catch {
    return `${Number(amount).toFixed(2)} ${currency}`
  }
}

function when(iso) {
  return iso ? new Date(iso).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) : ''
}

function pill(p) {
  const colors = {
    goaffpro: 'bg-purple-100 text-purple-800',
    refersion: 'bg-blue-100 text-blue-800',
    impact: 'bg-pink-100 text-pink-800',
    sharesale: 'bg-emerald-100 text-emerald-800',
    manual: 'bg-amber-100 text-amber-800',
    none: 'bg-gray-100 text-gray-500',
  }
  return `text-[10px] uppercase font-bold px-2 py-0.5 rounded ${colors[p] || colors.none}`
}
</script>
