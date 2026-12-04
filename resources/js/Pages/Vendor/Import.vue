<template>
  <VendorLayout>
    <div class="mb-8">
      <h1 class="text-3xl font-bold">Import Products</h1>
      <p class="text-gray-600 mt-2">Import products from XML files or URLs</p>
      <div class="mt-4 flex flex-wrap items-center gap-3 text-sm">
        <a href="/vendor/import/template.xml" class="inline-flex items-center gap-1.5 text-blue-700 hover:text-blue-900 font-medium">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
          Download XML template
        </a>
        <span class="hidden sm:inline text-gray-400">·</span>
        <span class="text-gray-500">Also accepts Google Merchant (RSS) and Atom feeds.</span>
      </div>

      <!-- Active sync banner — Rudy Sep 22 asked to confirm the URL is
           saved and being pulled daily. -->
      <div v-if="currentFeedUrl" class="mt-4 p-3 rounded-lg border border-emerald-200 bg-emerald-50 flex items-center gap-3">
        <svg class="w-5 h-5 text-emerald-600 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
        <div class="text-sm min-w-0 flex-1">
          <div class="font-semibold text-emerald-900">Daily sync active</div>
          <div class="text-emerald-800 text-[13px] mt-0.5 truncate">
            Pulling from <span class="font-mono">{{ currentFeedUrl }}</span>
          </div>
          <div v-if="lastSyncedAt" class="text-emerald-700 text-[12px] mt-0.5">Last synced {{ humanTime(lastSyncedAt) }}. Next pull runs at 5:00 UTC daily.</div>
        </div>
      </div>
    </div>

    <!-- Import Sections -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
      <!-- File Upload Section -->
      <div class="bg-white rounded-lg shadow p-6">
        <h2 class="text-xl font-semibold mb-4">Import from File</h2>
        <form @submit.prevent="uploadFile">
          <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-2">Select XML File</label>
            <input 
              type="file" 
              @change="handleFileSelect" 
              accept=".xml"
              class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100"
            />
          </div>
          <button 
            type="submit" 
            :disabled="!fileForm.file || fileForm.processing"
            class="w-full bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed"
          >
            {{ fileForm.processing ? 'Importing...' : 'Import from File' }}
          </button>
        </form>
      </div>

      <!-- URL Import Section -->
      <div class="bg-white rounded-lg shadow p-6">
        <h2 class="text-xl font-semibold mb-4">Import from URL</h2>
        <form @submit.prevent="importFromUrl">
          <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-2">XML URL</label>
            <input 
              v-model="urlForm.url" 
              type="url" 
              placeholder="https://example.com/products.xml"
              class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
            />
          </div>
          <button 
            type="submit" 
            :disabled="!urlForm.url || urlForm.processing"
            class="w-full bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700 disabled:opacity-50 disabled:cursor-not-allowed"
          >
            {{ urlForm.processing ? 'Importing...' : 'Import from URL' }}
          </button>
        </form>
      </div>
    </div>

    <!-- Products Table -->
    <div class="bg-white rounded-lg shadow">
      <div class="p-6 border-b border-gray-200">
        <h2 class="text-xl font-semibold">Imported Products</h2>
        <p class="text-gray-600 mt-1">Total: {{ products.length }} products</p>
      </div>
      
      <!-- Phones show the picture and name columns; price and the links
           move under the name instead of scrolling off to the right. -->
      <div class="overflow-x-auto">
        <table class="w-full">
          <thead class="bg-gray-50">
            <tr>
              <th class="pl-4 pr-2 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Product</th>
              <th class="pl-2 pr-4 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Name</th>
              <th class="hidden sm:table-cell px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Price</th>
              <th class="hidden sm:table-cell px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">URL</th>
              <th class="hidden sm:table-cell px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
            </tr>
          </thead>
          <tbody class="bg-white divide-y divide-gray-200">
            <tr v-for="product in products" :key="product.id" class="hover:bg-gray-50">
              <td class="pl-4 pr-2 sm:px-6 py-4 whitespace-nowrap">
                <div class="flex-shrink-0 h-14 w-14 sm:h-16 sm:w-16">
                  <img v-if="product.image_url" :src="product.image_url" alt="Product" class="h-14 w-14 sm:h-16 sm:w-16 object-cover rounded" loading="lazy">
                  <div v-else class="h-14 w-14 sm:h-16 sm:w-16 bg-gray-200 rounded flex items-center justify-center">
                    <span class="text-gray-400 text-xs">No Image</span>
                  </div>
                </div>
              </td>
              <td class="pl-2 pr-4 sm:px-6 py-4 sm:whitespace-nowrap">
                <div class="text-sm font-medium text-gray-900">{{ product.name }}</div>
                <div class="sm:hidden mt-1.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                  <span class="text-gray-900">{{ product.price }}</span>
                  <a v-if="product.product_url" :href="product.product_url" target="_blank" class="text-indigo-600 hover:text-indigo-900">View Product</a>
                  <button @click="deleteProduct(product.id)" class="font-medium text-red-600 hover:text-red-900">Delete</button>
                </div>
              </td>
              <td class="hidden sm:table-cell px-6 py-4 whitespace-nowrap">
                <div class="text-sm text-gray-900">{{ product.price }}</div>
              </td>
              <td class="hidden sm:table-cell px-6 py-4 whitespace-nowrap">
                <a v-if="product.product_url" :href="product.product_url" target="_blank" class="text-indigo-600 hover:text-indigo-900 text-sm">
                  View Product
                </a>
                <span v-else class="text-gray-400 text-sm">No URL</span>
              </td>
              <td class="hidden sm:table-cell px-6 py-4 whitespace-nowrap text-sm font-medium">
                <button @click="deleteProduct(product.id)" class="text-red-600 hover:text-red-900">
                  Delete
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      
      <div v-if="products.length === 0" class="p-6 text-center text-gray-500">
        No products imported yet.
      </div>
    </div>
  </VendorLayout>
</template>

<script setup>
import { useForm, usePage } from '@inertiajs/vue3'
import VendorLayout from './Layout.vue'

const props = defineProps({
  products: {
    type: Array,
    default: () => []
  },
  currentFeedUrl: { type: String, default: null },
  lastSyncedAt: { type: String, default: null },
})
const { currentFeedUrl, lastSyncedAt } = props

function humanTime(iso) {
  if (!iso) return ''
  const then = new Date(iso).getTime()
  const now = Date.now()
  const mins = Math.round((now - then) / 60000)
  if (mins < 1) return 'just now'
  if (mins < 60) return `${mins} min ago`
  const hrs = Math.round(mins / 60)
  if (hrs < 24) return `${hrs} hr ago`
  const days = Math.round(hrs / 24)
  return `${days} day${days === 1 ? '' : 's'} ago`
}

const fileForm = useForm({
  file: null,
  _token: usePage().props.csrf_token
})

const urlForm = useForm({
  url: '',
  _token: usePage().props.csrf_token
})

function handleFileSelect(event) {
  const file = event.target.files[0]
  if (file) {
    fileForm.file = file
  }
}

function uploadFile() {
  if (fileForm.file) {
    fileForm.post('/vendor/import/file', {
      onSuccess: () => {
        fileForm.file = null
        // Reset file input
        const fileInput = document.querySelector('input[type="file"]')
        if (fileInput) fileInput.value = ''
      }
    })
  }
}

function importFromUrl() {
  urlForm.post('/vendor/import/url', {
    onSuccess: () => {
      urlForm.url = ''
    }
  })
}

function deleteProduct(productId) {
  if (confirm('Are you sure you want to delete this product?')) {
    const deleteForm = useForm({
      _token: usePage().props.csrf_token
    })
    
    deleteForm.delete(`/vendor/products/${productId}`, {
      onSuccess: () => {
        console.log('Product deleted successfully')
      }
    })
  }
}
</script> 