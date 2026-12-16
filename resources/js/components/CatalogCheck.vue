<template>
  <div class="space-y-3">
    <!-- No <form>: admin's vendor page is one big form, and Enter here
         must check the store, not save the vendor. -->
    <div class="space-y-2">
      <label :for="inputId" class="block text-sm font-medium text-slate-700">{{ label }}</label>
      <div class="flex flex-col sm:flex-row gap-2">
        <input
          :id="inputId"
          v-model="url"
          type="text"
          inputmode="url"
          autocomplete="url"
          spellcheck="false"
          :placeholder="placeholder"
          @keydown.enter.prevent="check"
          class="flex-1 min-w-0 h-10 px-3 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-slate-400"
        />
        <button
          type="button"
          :disabled="checking || !url.trim()"
          class="h-10 px-4 text-sm font-semibold text-white bg-slate-800 rounded-lg hover:bg-slate-700 disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2 whitespace-nowrap"
          @click="check"
        >
          <svg v-if="checking" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.4 0 0 5.4 0 12h4z"/></svg>
          {{ checking ? 'Checking…' : (result ? 'Check again' : buttonLabel) }}
        </button>
      </div>

      <div v-if="showKey || result?.status === 'needs_key'">
        <label :for="inputId + '-key'" class="block text-xs font-medium text-slate-600 mb-1">Key for the product list</label>
        <input
          :id="inputId + '-key'"
          v-model="key"
          type="password"
          autocomplete="off"
          placeholder="Paste the key"
          @keydown.enter.prevent="check"
          class="w-full h-10 px-3 text-sm font-mono border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-slate-400"
        />
        <p class="text-[11px] text-slate-500 mt-1">Used only to read the list and stored encrypted. It is never shown again.</p>
      </div>
      <button v-else type="button" class="text-xs text-slate-500 underline underline-offset-2 hover:text-slate-700" @click="showKey = true">
        The product list needs a key
      </button>
    </div>

    <p v-if="checking" class="text-xs text-slate-500" role="status">Looking for products. This can take up to 30 seconds.</p>
    <p v-if="error" class="text-sm text-rose-700" role="alert">{{ error }}</p>

    <div aria-live="polite">
      <!-- Found -->
      <div v-if="result && result.status === 'found'" class="rounded-lg border border-emerald-200 bg-emerald-50/60 p-4 space-y-3">
        <div class="flex items-start gap-2">
          <svg class="w-5 h-5 text-emerald-600 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
          <div class="min-w-0">
            <p class="text-sm font-semibold text-emerald-900">{{ result.message }}</p>
            <p v-if="foundHint && !connectUrl" class="text-xs text-emerald-800 mt-0.5">{{ foundHint }}</p>
          </div>
        </div>

        <ul v-if="result.notes?.length" class="text-xs text-amber-900 bg-amber-50 border border-amber-200 rounded-md p-2.5 pl-6 space-y-1 list-disc">
          <li v-for="(note, i) in result.notes" :key="i">{{ note }}</li>
        </ul>

        <div v-if="result.preview?.length">
          <div class="overflow-x-auto">
            <table class="min-w-full text-xs">
              <thead>
                <tr class="text-left text-slate-500">
                  <th class="py-1 pr-3 font-medium">Product</th>
                  <th class="py-1 pr-3 font-medium">Price</th>
                  <th class="py-1 pr-3 font-medium">Stock</th>
                  <th class="py-1 font-medium">Listed under</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, i) in result.preview" :key="i" class="border-t border-emerald-100 align-top">
                  <td class="py-1.5 pr-3 text-slate-800">
                    <a v-if="row.url" :href="row.url" target="_blank" rel="noopener nofollow" class="hover:underline">{{ row.name }}</a>
                    <span v-else>{{ row.name }}</span>
                  </td>
                  <td class="py-1.5 pr-3 whitespace-nowrap text-slate-800">
                    {{ money(row.sale_price ?? row.price) }}
                    <span v-if="row.sale_price != null && row.price != null" class="text-slate-400 line-through ml-1">{{ money(row.price) }}</span>
                  </td>
                  <td class="py-1.5 pr-3 whitespace-nowrap" :class="row.in_stock === false ? 'text-rose-700' : 'text-slate-700'">
                    {{ row.in_stock === true ? 'In stock' : (row.in_stock === false ? 'Sold out' : '–') }}
                  </td>
                  <td class="py-1.5 text-slate-700">{{ row.compare ? row.compare.name : 'Our team files it' }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <p class="text-[11px] text-slate-500 mt-1">
            {{ result.pages != null
              ? 'A sample from the pages we read. The import reads every product page.'
              : (result.preview.length < result.count ? `The first ${result.preview.length} we found.` : 'Everything we found.') }}
            Prices in {{ result.currency || 'the store\'s currency' }}.
          </p>
        </div>

        <div v-if="connectUrl" class="pt-1">
          <button
            type="button"
            :disabled="connecting || connected"
            class="h-9 px-4 text-sm font-semibold text-white bg-emerald-700 rounded-lg hover:bg-emerald-600 disabled:opacity-60 disabled:cursor-not-allowed"
            @click="connect"
          >
            {{ connected ? 'Connected' : (connecting ? 'Connecting…' : connectLabel) }}
          </button>
          <p v-if="connectMessage" class="text-xs text-emerald-800 mt-2">{{ connectMessage }}</p>
        </div>
      </div>

      <!-- Not found, blocked, needs a key, or the address failed -->
      <div v-else-if="result" class="rounded-lg border border-amber-200 bg-amber-50/70 p-4 space-y-2">
        <p class="text-sm font-semibold text-amber-900">{{ headline }}</p>
        <p class="text-sm text-amber-900">{{ result.reason }}</p>
        <div v-if="advice.length">
          <p class="text-xs font-semibold text-amber-900 mt-2">{{ you ? 'What you can do:' : 'What the vendor can do:' }}</p>
          <ul class="list-disc pl-5 text-xs text-amber-900 space-y-1 mt-1">
            <li v-for="item in advice" :key="item.key">
              {{ item.text }}
              <a v-if="item.link" :href="item.link.href" class="underline underline-offset-2 font-medium" download>{{ item.link.label }}</a>
            </li>
          </ul>
        </div>
        <div v-if="result.preview?.length" class="text-xs text-amber-900">
          We could read: {{ result.preview.map(r => r.name).join(', ') }}.
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
// "Can we import this store's products?" One check, three places: step 4
// of the vendor signup, the vendor dashboard (Integrations) and admin
// (vendor page, Integration tab). The server (App\Services\Catalog\
// CatalogCheck) keeps what it found under a token; the browser gets the
// token, never a key or an import setting.
import { computed, ref, watch } from 'vue'
import axios from 'axios'

const props = defineProps({
  checkUrl: { type: String, required: true },
  // Admin and the vendor dashboard connect right away; the signup sends
  // the token with the form instead.
  connectUrl: { type: String, default: null },
  initialUrl: { type: String, default: '' },
  label: { type: String, default: 'Your store or product list' },
  placeholder: { type: String, default: 'yourstore.com, or a link to your product list' },
  buttonLabel: { type: String, default: 'Check my store' },
  connectLabel: { type: String, default: 'Import from here every day' },
  foundHint: { type: String, default: '' },
  // Wording: "you" for vendors, "the vendor" for admin.
  you: { type: Boolean, default: true },
})

const emit = defineEmits(['result', 'connected'])

const inputId = `catalog-check-${Math.random().toString(36).slice(2, 8)}`
const startUrl = (props.initialUrl || '').trim()
const url = ref(startUrl === 'https://' || startUrl === 'http://' ? '' : startUrl)
const key = ref('')
const showKey = ref(false)
const checking = ref(false)
const connecting = ref(false)
const connected = ref(false)
const connectMessage = ref('')
const error = ref('')
const result = ref(null)
const checkedUrl = ref('')

// A result belongs to the address it was made for.
watch(url, (value) => {
  if (result.value && value.trim() !== checkedUrl.value) {
    result.value = null
    connected.value = false
    connectMessage.value = ''
    emit('result', null)
  }
})

const headline = computed(() => ({
  needs_key: 'This product list needs a key',
  blocked: 'Our check was blocked',
  not_found: props.you ? 'We could not find your products automatically' : 'We could not find the products automatically',
  error: 'We could not check that address',
}[result.value?.status] || 'We could not check that address'))

const TEMPLATE = '/downloads/peptidemap-product-list-template.csv'

const advice = computed(() => (result.value?.advice || []).map((item) => {
  if (item === 'woo_key') {
    return {
      key: item,
      text: props.you
        ? 'Connect with a WooCommerce key (read-only access).'
        : 'Ask for a WooCommerce key (read-only), then add it under API Credentials, or use Connect WooCommerce.',
    }
  }
  if (item === 'allow_bot') {
    return {
      key: item,
      text: props.you
        ? 'Ask your web host (or Cloudflare) to let "PeptideMap" visit your product pages, then check again.'
        : 'Ask the vendor to let "PeptideMap" through their firewall (Cloudflare), then check again.',
    }
  }
  if (item === 'product_list') {
    return {
      key: item,
      text: (props.you ? 'Share a product list' : 'Ask for a product list')
        + ': a Google Sheet (shared as "Anyone with the link"), a CSV file link, or a JSON file, with each product\'s name, size, price, stock and page link. Then check that link here.',
      link: { href: TEMPLATE, label: 'Download the template' },
    }
  }
  return null
}).filter(Boolean))

function money(value) {
  if (value == null) return '–'
  const currency = result.value?.currency
  if (currency) {
    try {
      return new Intl.NumberFormat(undefined, { style: 'currency', currency }).format(value)
    } catch (e) { /* unknown code: plain number below */ }
  }
  return Number(value).toFixed(2)
}

function messageFrom(e) {
  const status = e?.response?.status
  if (status === 419) return 'Your session expired. Reload the page and try again.'
  if (status === 429) return e.response.data?.message || 'Too many checks. Try again later.'
  const data = e?.response?.data
  if (data?.errors) {
    const first = Object.values(data.errors)[0]
    if (Array.isArray(first) && first[0]) return first[0]
  }
  return data?.message || 'The check did not finish. Try again in a minute.'
}

async function check() {
  const address = url.value.trim()
  if (!address || checking.value) return
  checking.value = true
  error.value = ''
  connected.value = false
  connectMessage.value = ''
  try {
    const { data } = await axios.post(props.checkUrl, { url: address, key: key.value.trim() || null })
    result.value = data
    checkedUrl.value = address
    emit('result', data)
  } catch (e) {
    result.value = null
    error.value = messageFrom(e)
    emit('result', null)
  } finally {
    checking.value = false
  }
}

async function connect() {
  if (!props.connectUrl || !result.value?.token || connecting.value) return
  connecting.value = true
  error.value = ''
  try {
    const { data } = await axios.post(props.connectUrl, { token: result.value.token })
    connected.value = true
    connectMessage.value = data?.message || 'Connected.'
    emit('connected', data)
  } catch (e) {
    error.value = messageFrom(e)
  } finally {
    connecting.value = false
  }
}
</script>
