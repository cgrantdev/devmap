<template>
  <div class="min-h-screen flex">
    <!-- Sidebar -->
    <aside class="w-60 bg-[#0F172A] text-white flex-shrink-0 flex flex-col sticky top-0 h-screen overflow-y-auto">
      <!-- Logo -->
      <div class="px-5 py-4 border-b border-white/[0.06]">
        <a href="/admin/dashboard" class="flex items-center gap-2.5">
          <img :src="'/images/logo.png?v=2'" alt="PeptideMaps" class="h-8 brightness-0 invert" />
          <span class="text-[10px] text-white/40 uppercase tracking-[0.1em] border-l border-white/10 pl-2.5 ml-0.5">Admin</span>
        </a>
      </div>

      <!-- Navigation -->
      <nav class="flex-1 px-3 py-4 space-y-6">
        <!-- Overview -->
        <div>
          <NavItem v-if="!$page.props.is_seo_agency" href="/admin/dashboard" icon="dashboard" label="Dashboard" />
          <NavItem v-if="!$page.props.is_seo_agency" href="/admin/analytics" icon="chart" label="Analytics" />
          <NavItem href="/admin/seo" icon="chart" label="SEO Dashboard" />
          <NavItem v-if="$page.props.is_ceo && !$page.props.is_seo_agency && !$page.props.is_agency_preview_active" href="/admin/ceo" icon="crown" label="CEO" />
        </div>

        <!-- Catalog — hidden for seo_agency; they get the SEO-scoped versions below -->
        <div v-if="!$page.props.is_seo_agency">
          <div class="px-3 mb-2 text-[10px] uppercase tracking-[0.12em] font-semibold text-white/30">Catalog</div>
          <NavItem href="/admin/applicants" icon="user-plus" label="Applicants" :badge="$page.props.pending_vendors_count" badge-color="red" />
          <NavItem href="/admin/vendor-submissions" icon="clipboard" label="Vendor submissions" :badge="$page.props.pending_vendor_submissions_count" badge-color="yellow" />
          <NavItem href="/admin/vendors" icon="store" label="Vendors" />
          <NavItem href="/admin/products" icon="package" label="Products" />
          <NavItem href="/admin/categories" icon="folder" label="Categories" />
          <NavItem href="/admin/deals" icon="tag" label="Deals & Coupons" />
          <NavItem v-if="$page.props.can_see_affiliates" href="/admin/affiliates" icon="dollar" label="Affiliates" />
        </div>

        <!-- SEO Tools — only shown to the agency (and in agency preview) -->
        <div v-if="$page.props.is_seo_agency">
          <div class="px-3 mb-2 text-[10px] uppercase tracking-[0.12em] font-semibold text-white/30">SEO Tools</div>
          <NavItem href="/admin/seo/brands" icon="store" label="Brand SEO" />
          <NavItem href="/admin/seo/products" icon="package" label="Product SEO" />
          <NavItem href="/admin/seo/categories" icon="layers" label="Compound SEO" />
          <NavItem href="/admin/seo/calculators" icon="file" label="Calculator SEO" />
          <NavItem href="/admin/seo/coupons" icon="tag" label="Coupon SEO" />
          <NavItem href="/admin/seo/pages" icon="file" label="Pages SEO" />
          <NavItem href="/admin/redirects" icon="refresh" label="Redirects" />
          <NavItem href="/admin/content-scanner" icon="search" label="Content Scanner" />
          <NavItem href="/admin/seo/changelog" icon="clipboard" label="SEO Changelog" />
        </div>

        <!-- Ingestion — hidden for seo_agency role entirely -->
        <div v-if="!$page.props.is_seo_agency">
          <div class="px-3 mb-2 text-[10px] uppercase tracking-[0.12em] font-semibold text-white/30">Ingestion</div>
          <NavItem href="/admin/discover" icon="search" label="Vendor Discovery" />
          <NavItem href="/admin/product-scraping" icon="refresh" label="Scraping" />
          <NavItem href="/admin/staged-products" icon="clipboard" label="Staged Products" />
        </div>

        <!-- Content -->
        <div>
          <div class="px-3 mb-2 text-[10px] uppercase tracking-[0.12em] font-semibold text-white/30">Content</div>
          <NavItem href="/admin/blogs" icon="file" label="Blog Posts" />
          <NavItem href="/admin/encyclopedia-entries" icon="book" label="Encyclopedia" />
          <NavItem v-if="!$page.props.is_seo_agency" href="/admin/research" icon="file" label="Research" />
        </div>

        <!-- Marketing — hidden for seo_agency -->
        <div v-if="!$page.props.is_seo_agency">
          <div class="px-3 mb-2 text-[10px] uppercase tracking-[0.12em] font-semibold text-white/30">Marketing</div>
          <NavItem href="/admin/banners" icon="image" label="Homepage Banners" />
          <NavItem href="/admin/reviews" icon="message" label="Reviews" :badge="$page.props.pending_reviews_count" badge-color="yellow" />
          <NavItem href="/admin/subscribers" icon="users" label="Email list" />
        </div>

        <!-- System — hidden for seo_agency -->
        <div v-if="!$page.props.is_seo_agency">
          <div class="px-3 mb-2 text-[10px] uppercase tracking-[0.12em] font-semibold text-white/30">System</div>
          <NavItem href="/admin/users" icon="users" label="Users" />
          <NavItem href="/admin/settings" icon="settings" label="Settings" />
        </div>
      </nav>

      <!-- Account + logout -->
      <div class="px-3 py-4 border-t border-white/[0.06] space-y-1">
        <a href="/admin/profile" class="w-full flex items-center gap-3 px-3 py-2 text-[13px] text-white/50 hover:text-white hover:bg-white/[0.06] transition-colors">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
          </svg>
          Account &amp; password
        </a>
        <form @submit.prevent="logout">
          <button type="submit" class="w-full flex items-center gap-3 px-3 py-2 text-[13px] text-white/50 hover:text-white hover:bg-white/[0.06] transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
              <path d="m16 17 5-5-5-5"/><path d="M21 12H9"/><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/>
            </svg>
            Logout
          </button>
        </form>
      </div>
    </aside>

    <!-- Main content -->
    <main class="flex-1 min-h-screen bg-[color:var(--color-bg)]">
      <!-- View-only banner for admin_viewer role -->
      <div v-if="isAdminViewer" class="bg-amber-50 border-b border-amber-200 px-6 py-2.5 flex items-center justify-center gap-2 text-[13px] text-amber-900">
        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
          <path d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
          <circle cx="12" cy="12" r="3"/>
        </svg>
        <span><strong>View-only mode.</strong> Your account can browse the admin panel but cannot create, edit, or delete any data.</span>
      </div>

      <!-- Agency-preview banner — shown globally when preview_as_agency is on -->
      <div v-if="page.props.is_agency_preview_active" class="bg-indigo-50 border-b border-indigo-200 px-6 py-2.5 flex items-center justify-center gap-3 text-[13px] text-indigo-900">
        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
          <path d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
          <circle cx="12" cy="12" r="3"/>
        </svg>
        <span><strong>Previewing agency view.</strong> Sidebar + access restricted to what Advantage Collective sees.</span>
        <a href="/admin/seo?view=exit" class="font-semibold underline underline-offset-2 hover:text-indigo-700">Exit preview</a>
      </div>

      <!-- Flash error (e.g. blocked write attempts for view-only accounts) -->
      <div v-if="page.props.flash?.error" class="bg-red-50 border-b border-red-200 px-6 py-2.5 flex items-center justify-center gap-2 text-[13px] text-red-800">
        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
        </svg>
        <span>{{ page.props.flash.error }}</span>
      </div>

      <div class="p-6 lg:p-8">
        <slot />
      </div>
    </main>

    <!-- Loading overlay -->
    <div v-if="isLoading" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm">
      <div class="flex flex-col items-center">
        <svg class="animate-spin h-10 w-10 text-white mb-3" fill="none" viewBox="0 0 24 24">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z" />
        </svg>
        <span class="text-white text-sm font-medium">{{ loadingMessage }}</span>
      </div>
    </div>
  </div>
</template>

<script setup>
import { useForm, usePage, Link } from '@inertiajs/vue3'
import { useAdminLoading } from '../../composables/useAdminLoading'
import { useToast } from '../../composables/useToast'
import { h, defineComponent, computed } from 'vue'
import { createToastInterface, globalEventBus } from 'vue-toastification'
import 'vue-toastification/dist/index.css'

// Toasts are admin-only, so the container mounts here (once per tab) rather
// than globally in app.js. useToast() falls back to the same globalEventBus
// when no plugin is installed, so every existing call keeps working.
if (typeof window !== 'undefined' && !window.__pmapToastContainer) {
  window.__pmapToastContainer = true
  createToastInterface({
    eventBus: globalEventBus,
    position: 'top-right',
    timeout: 3000,
    closeOnClick: true,
    pauseOnFocusLoss: true,
    pauseOnHover: true,
    draggable: true,
    draggablePercent: 0.6,
    showCloseButtonOnHover: false,
    hideProgressBar: false,
    closeButton: 'button',
    icon: true,
    rtl: false,
    transition: 'Vue-Toastification__bounce',
    maxToasts: 5,
    newestOnTop: true,
  })
}

const { isLoading, loadingMessage } = useAdminLoading()
const { toast } = useToast()

const page = usePage()

const isAdminViewer = computed(() => page.props.auth?.user?.role === 'admin_viewer')

const form = useForm({
  _token: page.props.csrf_token
})

function logout() {
  form.post('/admin/logout', {
    onSuccess: () => { window.location.href = '/admin/login' }
  })
}

// Reusable nav item component
const NavItem = defineComponent({
  props: {
    href: String,
    icon: String,
    label: String,
    badge: { type: Number, default: 0 },
    badgeColor: { type: String, default: 'red' },
  },
  setup(props) {
    const icons = {
      dashboard: 'M3 3h7v9H3V3zm11 0h7v5h-7V3zm0 9h7v9h-7v-9zM3 16h7v5H3v-5z',
      chart: 'M3 3v18h18M18 9l-5 5-3-3-5 5',
      store: 'M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z',
      'user-plus': 'M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2M19 8v6M16 11h6M9 11a4 4 0 100-8 4 4 0 000 8z',
      package: 'M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3zm0 9l8-4.5M12 12v9M4 7.5l8 4.5',
      folder: 'M22 19a2 2 0 01-2 2H4a2 2 0 01-2-2V5a2 2 0 012-2h5l2 3h9a2 2 0 012 2z',
      tag: 'M20.59 13.41l-7.17 7.17a2 2 0 01-2.83 0L2 12V2h10l8.59 8.59a2 2 0 010 2.82zM7 7h.01',
      refresh: 'M1 4v6h6M23 20v-6h-6M20.49 9A9 9 0 005.64 5.64L1 10m22 4l-4.64 4.36A9 9 0 013.51 15',
      clipboard: 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
      file: 'M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8zM14 2v6h6M16 13H8M16 17H8M10 9H8',
      book: 'M4 19.5A2.5 2.5 0 016.5 17H20M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z',
      image: 'M5 3h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2zm16 12l-3.09-3.09a2 2 0 00-2.82 0L6 21M9 9a2 2 0 11-4 0 2 2 0 014 0z',
      message: 'M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z',
      users: 'M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2M9 7a4 4 0 100-8 4 4 0 000 8zm14 14v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75',
      crown: 'M2 20h20l-2-11-5 4-5-8-5 8-5-4z',
      settings: 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-2 2 2 2 0 01-2-2v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83 0 2 2 0 010-2.83l.06-.06a1.65 1.65 0 00.33-1.82 1.65 1.65 0 00-1.51-1H3a2 2 0 01-2-2 2 2 0 012-2h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06a1.65 1.65 0 001.82.33H9a1.65 1.65 0 001-1.51V3a2 2 0 012-2 2 2 0 012 2v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06a1.65 1.65 0 00-.33 1.82V9a1.65 1.65 0 001.51 1H21a2 2 0 012 2 2 2 0 01-2 2h-.09a1.65 1.65 0 00-1.51 1z',
    }

    return () => {
      const isActive = page.url.startsWith(props.href)
      const badgeColors = { red: 'bg-red-500', yellow: 'bg-amber-500' }

      return h(Link, {
        href: props.href,
        class: [
          'w-full flex items-center gap-3 px-3 py-2 text-[13px] transition-colors',
          isActive
            ? 'bg-white/[0.08] text-white font-medium'
            : 'text-white/55 hover:text-white hover:bg-white/[0.04]',
        ].join(' '),
      }, () => [
        h('svg', {
          class: 'w-4 h-4 flex-shrink-0',
          viewBox: '0 0 24 24',
          fill: 'none',
          stroke: 'currentColor',
          'stroke-width': '2',
          'stroke-linecap': 'round',
          'stroke-linejoin': 'round',
          innerHTML: `<path d="${icons[props.icon] || icons.file}"/>`,
        }),
        h('span', { class: 'flex-1 truncate' }, props.label),
        props.badge > 0
          ? h('span', {
              class: `ml-auto text-[10px] font-bold px-1.5 py-0.5 text-white ${badgeColors[props.badgeColor] || 'bg-red-500'}`,
            }, String(props.badge))
          : null,
      ])
    }
  },
})
</script>
