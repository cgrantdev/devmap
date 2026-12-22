<template>
  <AdminLayout>
    <FormPage
      :title="vendor ? vendor.name : 'New Vendor'"
      back-label="Vendors"
      back-href="/admin/vendors"
      :tabs="[
        { id: 'general', label: 'General' },
        { id: 'contact', label: 'Contact' },
        { id: 'policies', label: 'Policies' },
        { id: 'marketing', label: 'Marketing' },
        { id: 'integration', label: 'Integration' },
        { id: 'seo', label: 'SEO' },
        { id: 'products', label: `Products (${(products || []).length})` },
      ]"
      v-model:active-tab="activeTab"
      :saving="editForm.processing"
      :saved="justSaved"
      @save="submitEditVendor"
    >
      <template #actions>
        <a
          v-if="vendor"
          :href="`/brand/${vendor.slug || vendor.name?.toLowerCase().replace(/\\s+/g, '-')}`"
          target="_blank"
          class="h-9 px-4 text-[13px] font-medium text-[color:var(--color-ink-muted)] border border-[color:var(--color-hairline)] hover:border-[color:var(--color-ink-subtle)] hover:text-[color:var(--color-ink)] transition-all flex items-center gap-1.5"
        >
          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6M15 3h6v6M10 14L21 3"/></svg>
          View storefront
        </a>
      </template>
      <!-- Error banner -->
      <div v-if="Object.keys(editForm.errors).length > 0" class="mb-6 px-4 py-3 bg-[color:var(--color-danger-bg)] border border-[#FECACA] text-[#991B1B] text-sm">
        <span v-for="(error, field) in editForm.errors" :key="field">{{ Array.isArray(error) ? error[0] : error }} </span>
      </div>

      <form @submit.prevent="submitEditVendor">

        <!-- GENERAL TAB -->
        <div v-show="activeTab === 'general'">
          <FormSection title="Basic Information" :columns="2">
            <FormField label="Vendor Name" required>
              <input v-model="editForm.name" type="text" required class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
            <FormField label="Website">
              <input v-model="editForm.shop_url" type="url" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
          </FormSection>

          <FormSection title="Description">
            <FormField label="About this vendor">
              <textarea v-model="editForm.description" rows="4" class="w-full px-3 py-2 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
          </FormSection>

          <FormSection title="Location & Details" :columns="2">
            <FormField label="HQ Location" hint="Vendor's physical location — where they're based.">
              <input v-model="editForm.location" type="text" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
            <FormField label="Founded Year">
              <input v-model.number="editForm.founded_year" type="number" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
            <FormField label="City" :hint="submissionsReady ? 'Shown on the coupon page next to where the vendor ships. Vendors can ask to change it from their dashboard.' : 'Available after the pending database update.'">
              <input v-model="editForm.city" type="text" maxlength="80" :disabled="!submissionsReady" placeholder="e.g. Austin" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15 disabled:bg-[color:var(--color-bg)]" />
            </FormField>
            <FormField label="State or region">
              <input v-model="editForm.region" type="text" maxlength="80" :disabled="!submissionsReady" placeholder="e.g. Texas" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15 disabled:bg-[color:var(--color-bg)]" />
            </FormField>
            <FormField label="Ships to" hint="Every country this vendor ships to. Drives the /brands location filter — vendors appear under each region they serve." class="md:col-span-2">
              <!-- Region-grouped picker + search — Colin PMAP Sep 30
                   (#10a). Same shape as onboarding, so admin + vendor
                   view the same UX for a 100+-country list. -->
              <div class="mb-2 flex items-center justify-between gap-2 flex-wrap">
                <div class="relative flex-1 max-w-sm">
                  <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                  <input
                    v-model="shipsToSearch"
                    type="text"
                    placeholder="Search countries…"
                    class="w-full h-9 pl-9 pr-3 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-slate-400"
                  />
                </div>
                <span class="text-[11px] ui-mono text-slate-400">{{ editForm.ships_to_ids.length }} selected</span>
              </div>
              <div class="space-y-3 max-h-[380px] overflow-y-auto pr-1 border border-slate-200 rounded-lg p-3 bg-slate-50/40">
                <div v-for="group in shipsToGroups" :key="group.region">
                  <div class="flex items-center justify-between mb-1.5">
                    <div class="text-[11px] uppercase tracking-[0.12em] font-semibold text-slate-600">{{ group.region }}</div>
                    <button
                      type="button"
                      @click="toggleShipsToRegion(group)"
                      class="text-[11px] font-semibold text-slate-500 hover:text-slate-700 underline"
                    >{{ regionAllSelected(group) ? 'Clear region' : 'Select all' }}</button>
                  </div>
                  <div class="flex flex-wrap gap-1.5">
                    <button
                      v-for="loc in group.countries"
                      :key="loc.id"
                      type="button"
                      @click="toggleShipsTo(loc.id)"
                      :class="[
                        'inline-flex items-center gap-1 h-8 px-3 rounded-full text-[12px] font-medium border transition-colors',
                        editForm.ships_to_ids.includes(loc.id)
                          ? 'bg-slate-800 text-white border-slate-800'
                          : 'bg-white text-slate-700 border-slate-300 hover:border-slate-500',
                      ]"
                    >
                      <svg v-if="editForm.ships_to_ids.includes(loc.id)" class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
                      {{ loc.name }}
                    </button>
                  </div>
                </div>
                <div v-if="!shipsToGroups.length" class="text-sm text-slate-500 text-center py-4">
                  No countries match "{{ shipsToSearch }}"
                </div>
              </div>
              <p v-if="!(locations && locations.length)" class="text-xs text-slate-500 italic mt-1">No locations configured — add via /admin/locations first.</p>
            </FormField>
          </FormSection>

          <FormSection title="Status">
            <div class="flex flex-wrap gap-6">
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" v-model="editForm.is_active" class="w-4 h-4 accent-[color:var(--color-accent-600)]" /> Active</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" v-model="editForm.top_vendor" class="w-4 h-4 accent-[color:var(--color-accent-600)]" /> Top Vendor</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" v-model="editForm.featured" class="w-4 h-4 accent-[color:var(--color-accent-600)]" /> Featured</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" v-model="editForm.is_partner" class="w-4 h-4 accent-[color:var(--color-accent-600)]" /> Partner</label>
            </div>
          </FormSection>

          <FormSection title="Media" :columns="2">
            <FormField label="Banner Image">
              <input type="file" accept="image/*" @change="handleFileChange($event, 'banner')" class="text-sm" />
              <img v-if="bannerPreview || currentBannerUrl" :src="bannerPreview || currentBannerUrl" class="mt-2 h-20 object-cover border border-[color:var(--color-hairline)]" />
            </FormField>
            <FormField label="Logo (PNG)">
              <input type="file" accept=".png,image/png" @change="handleFileChange($event, 'logo')" class="text-sm" />
              <img v-if="logoPreview || currentLogoUrl" :src="logoPreview || currentLogoUrl" class="mt-2 h-16 object-contain border border-[color:var(--color-hairline)]" />
            </FormField>
          </FormSection>
        </div>

        <!-- CONTACT TAB -->
        <div v-show="activeTab === 'contact'">
          <FormSection v-if="vendor.login_email" title="Sign-in">
            <FormField label="Login email">
              <VendorLoginEmail
                :brand-id="vendor.id"
                :email="vendor.login_email"
                :vendor-name="vendor.name"
                @saved="(email) => (loginEmail = email)"
              />
            </FormField>
          </FormSection>
          <FormSection title="Contact Information" :columns="2">
            <FormField label="Contact email" hint="Shown on their vendor page. Separate from the login email.">
              <input v-model="editForm.contact_email" type="email" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
            <FormField label="Phone">
              <input v-model="editForm.phone_number" type="tel" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
          </FormSection>
          <FormSection title="Business Hours">
            <FormField label="Hours" hint="e.g., Mon-Fri: 9AM-6PM EST">
              <input v-model="editForm.business_hours" type="text" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
          </FormSection>
        </div>

        <!-- POLICIES TAB -->
        <div v-show="activeTab === 'policies'">
          <FormSection title="Shipping">
            <FormField label="Shipping Information">
              <textarea v-model="editForm.shipping_info" rows="3" class="w-full px-3 py-2 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
          </FormSection>
          <FormSection title="Returns">
            <FormField label="Return Policy">
              <textarea v-model="editForm.return_policy" rows="3" class="w-full px-3 py-2 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
          </FormSection>
          <!-- Manufacturing + Independent Testing marketing copy —
               Colin PMAP #7a. These are separate from the verified
               cGMP / 7x-Tested BADGES (those are gated by the
               vendor_certification_claims workflow). Vendors write
               freeform prose here for their storefront. -->
          <FormSection title="Manufacturing">
            <FormField label="Manufacturing Notes" hint="Where + how the peptides are produced. Free-text — displays on the storefront.">
              <textarea v-model="editForm.manufacturing_notes" rows="4" placeholder="e.g. Manufactured in an ISO-certified US facility using pharmaceutical-grade precursors…" class="w-full px-3 py-2 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
          </FormSection>
          <FormSection title="Independent Testing">
            <FormField label="Independent Testing Notes" hint="Which labs test each batch + where results are published.">
              <textarea v-model="editForm.independent_testing_notes" rows="4" placeholder="e.g. Every batch is tested for purity, sterility, and endotoxins at an ISO/IEC 17025 lab. COAs available on each product page." class="w-full px-3 py-2 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
          </FormSection>

          <!-- COA screenshots for the vendor's coupon page (Dec 2026
               mockup). Each upload saves on its own, not with Save. -->
          <FormSection v-if="vendor" title="COAs on the coupon page">
            <p class="text-[12px] text-[color:var(--color-ink-muted)]">
              COAs the vendor sends us. Approved ones show on
              <a :href="`/coupon/${vendor.slug}`" target="_blank" rel="noopener" class="underline">/coupon/{{ vendor.slug }}</a>
              in this order, marked as supplied by the vendor. The page only exists while the vendor has a coupon code.
              Yours go live at once; vendors' uploads wait in <a href="/admin/vendor-submissions" class="underline">Vendor submissions</a>.
              An image (JPG, PNG, WebP) or a PDF, up to {{ coaMaxMb }} MB.
            </p>
            <div v-if="coas.length" class="grid grid-cols-2 sm:grid-cols-4 gap-3">
              <div v-for="c in coas" :key="c.id" class="border border-[color:var(--color-hairline)] bg-white overflow-hidden">
                <a :href="c.file_url || c.image_url" target="_blank" rel="noopener" class="block">
                  <img v-if="c.image_url" :src="c.image_url" :alt="`${c.compound} COA`" class="w-full aspect-[3/4] object-cover object-top bg-[color:var(--color-bg)]" />
                  <div v-else class="w-full aspect-[3/4] flex items-center justify-center bg-[color:var(--color-bg)] text-[11px] font-semibold uppercase tracking-wider text-[color:var(--color-ink-subtle)]">PDF, no picture</div>
                </a>
                <div class="p-2 text-[12px]">
                  <div v-if="c.status && c.status !== 'approved'" :class="['mb-1 inline-block text-[10px] uppercase tracking-wider font-bold px-1.5 py-0.5', c.status === 'pending' ? 'bg-amber-100 text-amber-900' : 'bg-red-100 text-red-800']">{{ c.status === 'pending' ? 'Waiting for review' : 'Rejected' }}</div>
                  <div class="font-semibold text-[color:var(--color-ink)] truncate">{{ c.compound }}<span v-if="c.is_pdf" class="font-normal text-[color:var(--color-ink-subtle)]"> · PDF</span></div>
                  <div class="text-[color:var(--color-ink-subtle)] truncate">{{ [c.lab, c.purity, c.batch ? `Batch ${c.batch}` : null, c.tested_on_label].filter(Boolean).join(' · ') || 'No lab, purity or date' }}</div>
                  <div v-if="c.product_id" class="text-[color:var(--color-ink-subtle)] truncate">For {{ coaProductLabel(c.product_id) || `listing #${c.product_id}` }}</div>
                  <button type="button" @click="deleteCoa(c)" class="mt-1 text-[11px] font-semibold text-red-700 hover:text-red-900 underline">Remove</button>
                </div>
              </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3 border border-[color:var(--color-hairline)] bg-[color:var(--color-bg)]">
              <div class="sm:col-span-2">
                <label class="block text-[11px] font-semibold text-[color:var(--color-ink-muted)] mb-1">COA file <span class="font-normal">(image or PDF)</span></label>
                <input ref="coaFileInput" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" @change="onCoaFile" class="block w-full text-sm" />
              </div>
              <div v-if="coaIsPdf" class="sm:col-span-2">
                <label class="block text-[11px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Picture of the PDF's first page <span class="font-normal">(optional; without one the card shows "Open PDF")</span></label>
                <input ref="coaThumbInput" type="file" accept="image/jpeg,image/png,image/webp" @change="onCoaThumb" class="block w-full text-sm" />
                <p class="mt-1 text-[11px] text-[color:var(--color-ink-muted)]">The PDF and this picture can be up to {{ coaMaxMb }} MB together.</p>
              </div>
              <div v-if="coaProducts.length" class="sm:col-span-2">
                <label class="block text-[11px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Listing <span class="font-normal">(optional; the listing this report is for)</span></label>
                <select v-model="coaForm.product_id" @change="onCoaProduct" class="w-full h-9 px-3 text-sm bg-white border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none">
                  <option value="">Not one listing</option>
                  <option v-for="p in coaProducts" :key="p.id" :value="String(p.id)">{{ p.label }}</option>
                </select>
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Compound and size</label>
                <input v-model="coaForm.compound" type="text" maxlength="120" placeholder="e.g. BPC-157 10mg" class="w-full h-9 px-3 text-sm bg-white border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Lab <span class="font-normal">(optional)</span></label>
                <input v-model="coaForm.lab" type="text" maxlength="120" placeholder="e.g. Janoshik" class="w-full h-9 px-3 text-sm bg-white border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Purity <span class="font-normal">(optional, as printed)</span></label>
                <input v-model="coaForm.purity" type="text" maxlength="40" placeholder="e.g. 99.4%" class="w-full h-9 px-3 text-sm bg-white border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Test date <span class="font-normal">(optional)</span></label>
                <input v-model="coaForm.tested_on" type="date" class="w-full h-9 px-3 text-sm bg-white border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none" />
              </div>
              <div v-if="coaProducts.length">
                <label class="block text-[11px] font-semibold text-[color:var(--color-ink-muted)] mb-1">Batch <span class="font-normal">(optional, as printed)</span></label>
                <input v-model="coaForm.batch" type="text" maxlength="80" class="w-full h-9 px-3 text-sm bg-white border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none" />
              </div>
              <div class="sm:col-span-2 flex items-center justify-end gap-3 flex-wrap">
                <span v-if="coaError" role="alert" class="text-[12px] text-red-700">{{ coaError }}</span>
                <button type="button" @click="uploadCoa" :disabled="!coaForm.file || !coaForm.compound.trim() || coaForm.processing" class="text-[12px] font-semibold text-white bg-[color:var(--color-accent-600)] hover:bg-[color:var(--color-accent-700)] disabled:opacity-50 disabled:cursor-not-allowed px-4 py-1.5">
                  {{ coaForm.processing ? 'Uploading…' : 'Upload COA' }}
                </button>
              </div>
            </div>
          </FormSection>

          <!-- Admin-force trust badges — Colin PMAP Sep 16. Bypasses
               the vendor doc-upload flow when Julia has proof out-of-
               band (email, previous claim, phone verification). Grants
               create an approved VendorCertificationClaim server-side;
               revokes delete the claim. Vendor upload remains the
               canonical path for self-serve submissions. -->
          <FormSection title="Trust Badges (admin)">
            <div class="md:col-span-2 flex flex-wrap gap-3">
              <button
                type="button"
                @click="toggleBadge('cgmp')"
                :class="[
                  'ui-focus inline-flex items-center gap-2 h-10 px-4 rounded-md text-sm font-semibold border-[1.5px] transition-all',
                  hasBadge('cgmp')
                    ? 'bg-emerald-600 text-white border-emerald-600'
                    : 'bg-white text-emerald-700 border-emerald-200 hover:bg-emerald-50',
                ]"
              >
                <svg v-if="hasBadge('cgmp')" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
                cGMP (vendor-reported) {{ hasBadge('cgmp') ? '· click to revoke' : '· click to grant' }}
              </button>
              <button
                type="button"
                @click="toggleBadge('testing_7x')"
                :class="[
                  'ui-focus inline-flex items-center gap-2 h-10 px-4 rounded-md text-sm font-semibold border-[1.5px] transition-all',
                  hasBadge('testing_7x')
                    ? 'bg-emerald-600 text-white border-emerald-600'
                    : 'bg-white text-emerald-700 border-emerald-200 hover:bg-emerald-50',
                ]"
              >
                <svg v-if="hasBadge('testing_7x')" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
                7+ Tested {{ hasBadge('testing_7x') ? '· click to revoke' : '· click to grant' }}
              </button>
            </div>
            <p class="md:col-span-2 text-[12px] text-[color:var(--color-ink-muted)] mt-1">Grants an approved claim without requiring a document upload. Prefer the vendor upload flow (<a href="/admin/certifications" class="text-[color:var(--color-accent-600)] underline">certification queue</a>) when a document is available.</p>
          </FormSection>
          <FormSection title="Payment Methods">
            <div class="flex flex-wrap gap-6">
              <label v-for="method in ['Credit Card', 'PayPal', 'Google Pay', 'Interac e-Transfer', 'Cryptocurrency', 'Bank Transfer']" :key="method" class="flex items-center gap-2 text-sm">
                <input type="checkbox" :value="method" v-model="editForm.payment_methods" class="w-4 h-4 accent-[color:var(--color-accent-600)]" />
                {{ method }}
              </label>
            </div>
          </FormSection>

          <!-- Why Choose (USPs) — Colin PMAP Sep 16: onboarding was
               the only place to edit these, so Julia couldn't fix
               them after a vendor went live. Admin-side picker plus
               the vendor Profile picker close that loop. -->
          <FormSection title="Why Choose (USPs)">
            <div class="md:col-span-2">
              <UspPicker v-model="editForm.usps" />
              <p class="text-[12px] text-[color:var(--color-ink-muted)] mt-2">Shown on the storefront as the "Why Choose {{ props.vendor?.name || '{brand}' }}?" panel.</p>
            </div>
          </FormSection>
        </div>

        <!-- MARKETING TAB -->
        <div v-show="activeTab === 'marketing'">
          <FormSection title="Affiliate / Referral Link">
            <FormField
              label="Referral URL"
              hint="Affiliate entry link, usually the shop homepage plus a tracking code (?ref=, affid, …). Buy (/go) still sends shoppers to the product URL and copies same-site tracking parameters from this link onto it. Visit website opens this URL directly. Paste from the Master List."
            >
              <input
                v-model="editForm.referral_url"
                type="url"
                placeholder="https://vendor.com/?ref=PMAP"
                class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] ui-mono focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15"
              />
              <p v-if="editForm.referral_url" class="mt-1.5 text-[11px] text-[color:var(--color-ink-subtle)]">
                Buy links go to each product's product URL. Same-site tracking parameters on <span class="ui-mono">{{ editForm.referral_url }}</span> are added to that product link. Visit website opens the referral URL itself. If a product has no product URL, Buy falls back to this link.
              </p>
              <p v-else class="mt-1.5 text-[11px] text-[color:var(--color-caution)]">
                No referral URL set. Buy links use the product URL plus PeptideMap UTMs. Visit website uses the shop URL.
              </p>
            </FormField>
          </FormSection>

          <FormSection title="Coupon & Affiliate" :columns="2">
            <FormField label="Coupon Code" :hint="editForm.coupon_boost_active ? 'A boost is running, so this shows its code and %. The vendor\'s own coupon comes back when it ends.' : 'Promo code visitors will use at this vendor\'s checkout'">
              <input v-model="editForm.coupon_code" type="text" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] ui-mono focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
            <FormField label="Discount %" hint="What the coupon takes off retail. Drives the 'PeptideMap Price' shown across the site.">
              <div class="relative">
                <input
                  v-model.number="editForm.coupon_discount_percent"
                  type="number"
                  min="0"
                  max="99"
                  step="0.5"
                  placeholder="e.g. 15"
                  class="w-full h-10 pl-3 pr-8 text-sm border border-[color:var(--color-hairline)] ui-mono focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15"
                />
                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-sm text-[color:var(--color-ink-subtle)] pointer-events-none">%</span>
              </div>
            </FormField>
            <!-- Coupon boost — Julia's limited-time promo trigger. Sets
                 the discount % to `boost_percent` until `expires_at`, then
                 the RevertExpiredCouponBoosts scheduler restores the prior
                 value. No Discord post since Nov 2026 (DISCORD_PROMOTION_POSTS). -->
            <div class="md:col-span-2 mt-2 p-4 rounded-lg bg-amber-50 border border-amber-200">
              <div class="flex items-baseline justify-between mb-2">
                <div>
                  <div class="text-sm font-semibold text-amber-900">Limited-time promotion</div>
                  <div class="text-[11px] text-amber-800/80">Temporarily bump the discount %. Auto-reverts on expiry.</div>
                </div>
                <span v-if="editForm.coupon_boost_active" class="text-[10px] uppercase tracking-wider font-bold bg-red-600 text-white px-2 py-0.5 rounded-full">● Boost active</span>
                <span v-else-if="editForm.coupon_boost_scheduled" class="text-[10px] uppercase tracking-wider font-bold bg-amber-600 text-white px-2 py-0.5 rounded-full">◷ Scheduled</span>
              </div>
              <div v-if="editForm.coupon_boost_active" class="mb-3 p-3 rounded border border-amber-200 bg-white text-[12px]">
                <div class="flex items-baseline justify-between gap-3 flex-wrap">
                  <div class="text-amber-900">
                    <span class="font-semibold">{{ editForm.coupon_discount_percent }}%</span>
                    <span v-if="editForm.coupon_boost_code"> · code <span class="ui-mono uppercase font-semibold">{{ editForm.coupon_boost_code }}</span></span>
                    until <span class="ui-mono">{{ formatBoostExpiry(editForm.coupon_boost_expires_at) }}</span>
                    <span class="text-amber-700"> · then back to <span class="ui-mono">{{ boostRevertsTo }}</span></span>
                  </div>
                  <button type="button" @click="cancelCouponBoost" class="text-[11px] font-semibold text-red-700 hover:text-red-900 underline">Cancel boost early</button>
                </div>
              </div>
              <div v-else-if="editForm.coupon_boost_scheduled" class="mb-3 p-3 rounded border border-amber-200 bg-white text-[12px]">
                <div class="flex items-baseline justify-between gap-3 flex-wrap">
                  <div class="text-amber-900">
                    <span class="font-semibold">{{ editForm.coupon_boost_percent }}%</span>
                    <span v-if="editForm.coupon_boost_code"> · code <span class="ui-mono uppercase font-semibold">{{ editForm.coupon_boost_code }}</span></span>
                    boost scheduled — activates <span class="ui-mono">{{ formatBoostExpiry(editForm.coupon_boost_starts_at) }}</span>,
                    ends <span class="ui-mono">{{ formatBoostExpiry(editForm.coupon_boost_expires_at) }}</span>
                  </div>
                  <button type="button" @click="cancelCouponBoost" class="text-[11px] font-semibold text-red-700 hover:text-red-900 underline">Cancel schedule</button>
                </div>
              </div>
              <div v-else class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                  <label class="block text-[11px] text-amber-900 mb-1">Boost %</label>
                  <div class="relative">
                    <input v-model.number="boostForm.percent" type="number" min="1" max="90" step="1" placeholder="e.g. 35" class="w-full h-9 pl-3 pr-8 text-sm border border-amber-300 rounded ui-mono focus:border-amber-500 focus:outline-none" />
                    <span class="absolute right-3 top-1/2 -translate-y-1/2 text-sm text-amber-700 pointer-events-none">%</span>
                  </div>
                </div>
                <div>
                  <label class="block text-[11px] text-amber-900 mb-1">Starts <span class="text-amber-700/70">(blank = now)</span></label>
                  <input v-model="boostForm.starts_at" type="datetime-local" class="w-full h-9 px-3 text-sm border border-amber-300 rounded ui-mono focus:border-amber-500 focus:outline-none" />
                </div>
                <div>
                  <label class="block text-[11px] text-amber-900 mb-1">Ends</label>
                  <input v-model="boostForm.expires_at" type="datetime-local" class="w-full h-9 px-3 text-sm border border-amber-300 rounded ui-mono focus:border-amber-500 focus:outline-none" />
                </div>
                <div class="sm:col-span-3">
                  <label class="block text-[11px] text-amber-900 mb-1">Boost code
                    <span v-if="editForm.coupon_code" class="text-amber-700/70">(blank = keep standard "{{ editForm.coupon_code }}")</span>
                    <span v-else class="text-amber-700/70">(this vendor has no code of its own; it goes back to none when the boost ends)</span>
                  </label>
                  <input v-model="boostForm.code" type="text" placeholder="e.g. MONDAY35" class="w-full h-9 px-3 text-sm border border-amber-300 rounded ui-mono uppercase focus:border-amber-500 focus:outline-none" />
                </div>
                <div class="sm:col-span-3 flex items-center justify-between gap-3 flex-wrap">
                  <div class="flex items-center gap-1">
                    <span class="text-[11px] text-amber-800/80 pr-1">End in:</span>
                    <button type="button" v-for="d in boostQuickDurations" :key="d.hours" @click="setBoostDuration(d.hours)" class="text-[11px] px-2 py-1 rounded border border-amber-300 bg-white hover:bg-amber-100 text-amber-900">{{ d.label }}</button>
                  </div>
                  <button type="button" @click="applyCouponBoost" :disabled="!boostForm.percent || !boostForm.expires_at" class="text-[12px] font-semibold text-white bg-amber-600 hover:bg-amber-700 disabled:bg-amber-300 disabled:cursor-not-allowed px-4 py-1.5 rounded">{{ boostForm.starts_at ? 'Schedule boost →' : 'Launch boost →' }}</button>
                </div>
              </div>
            </div>

            <!-- Stackable promotions (PMAP #3). Sitewide sales, coupon
                 codes, BOGOs, and category discounts. All stack with the
                 affiliate code by default. -->
            <div class="md:col-span-2 mt-4 p-4 rounded-lg bg-indigo-50 border border-indigo-200">
              <div class="flex items-baseline justify-between mb-3">
                <div>
                  <div class="text-sm font-semibold text-indigo-900">Stackable promotions</div>
                  <div class="text-[11px] text-indigo-800/80">Additional offers running alongside the base coupon. Stack with the affiliate code so referral credit isn't lost.</div>
                </div>
                <button type="button" @click="openPromoForm(null)" class="text-[12px] font-semibold text-indigo-900 bg-white border border-indigo-300 hover:bg-indigo-100 rounded px-3 py-1">+ Add promotion</button>
              </div>

              <!-- Existing promos -->
              <div v-if="promotions && promotions.length" class="space-y-2 mb-3">
                <div v-for="p in promotions" :key="p.id" class="p-3 rounded border border-indigo-200 bg-white text-[12px]">
                  <div class="flex items-baseline justify-between gap-3 flex-wrap">
                    <div class="min-w-0 flex-1">
                      <div class="flex items-center gap-2 flex-wrap">
                        <span class="font-semibold text-indigo-900">{{ p.title }}</span>
                        <span class="text-[10px] uppercase tracking-wider font-bold px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-800">{{ promotionTypes[p.promo_type] }}</span>
                        <a v-if="p.review_status === 'pending'" href="/admin/vendor-submissions" class="text-[10px] uppercase tracking-wider font-bold px-1.5 py-0.5 rounded bg-amber-100 text-amber-900 underline">From vendor · waiting for review</a>
                        <span v-else-if="p.review_status === 'rejected'" class="text-[10px] uppercase tracking-wider font-bold px-1.5 py-0.5 rounded bg-red-100 text-red-800">From vendor · rejected</span>
                        <span v-if="p.is_live" class="text-[10px] uppercase tracking-wider font-bold px-1.5 py-0.5 rounded bg-red-600 text-white">● Live</span>
                        <span v-else-if="p.is_scheduled" class="text-[10px] uppercase tracking-wider font-bold px-1.5 py-0.5 rounded bg-amber-600 text-white">◷ Scheduled</span>
                        <span v-else-if="promoStatus(p) === 'ended'" class="text-[10px] uppercase tracking-wider font-bold px-1.5 py-0.5 rounded bg-slate-200 text-slate-600">Ended</span>
                        <span v-else class="text-[10px] uppercase tracking-wider font-bold px-1.5 py-0.5 rounded bg-slate-300 text-slate-700">Paused</span>
                      </div>
                      <div class="text-slate-700 mt-1 ui-mono">
                        <span v-if="p.percent != null">{{ p.percent }}%</span>
                        <span v-if="p.code"> · code <span class="uppercase">{{ p.code }}</span></span>
                        <span v-if="p.starts_at"> · starts {{ formatBoostExpiry(p.starts_at) }}</span>
                        <span v-if="p.ends_at"> · ends {{ formatBoostExpiry(p.ends_at) }}</span>
                        <span v-if="p.stacks_with_affiliate" class="text-emerald-700"> · stacks w/ affiliate</span>
                      </div>
                    </div>
                    <div class="flex items-center gap-2 flex-shrink-0">
                      <button type="button" @click="openPromoForm(p)" class="text-[11px] font-semibold text-indigo-700 hover:text-indigo-900 underline">Edit</button>
                      <button type="button" @click="deletePromo(p)" class="text-[11px] font-semibold text-red-700 hover:text-red-900 underline">Remove</button>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Add/edit form -->
              <div v-if="promoFormOpen" class="p-3 rounded border border-indigo-300 bg-white space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <div>
                    <label class="block text-[11px] text-indigo-900 mb-1">Type</label>
                    <select v-model="promoForm.promo_type" class="w-full h-9 px-3 text-sm border border-indigo-300 rounded focus:border-indigo-500 focus:outline-none">
                      <option v-for="(label, key) in promotionTypes" :key="key" :value="key">{{ label }}</option>
                    </select>
                  </div>
                  <div>
                    <label class="block text-[11px] text-indigo-900 mb-1">Title</label>
                    <input v-model="promoForm.title" type="text" placeholder="e.g. Labor Day Sale — 20% Off" class="w-full h-9 px-3 text-sm border border-indigo-300 rounded focus:border-indigo-500 focus:outline-none" />
                  </div>
                  <div>
                    <label class="block text-[11px] text-indigo-900 mb-1">Description <span class="text-indigo-700/70">(optional)</span></label>
                    <input v-model="promoForm.description" type="text" placeholder="Short blurb shown on the vendor card" class="w-full h-9 px-3 text-sm border border-indigo-300 rounded focus:border-indigo-500 focus:outline-none" />
                  </div>
                  <div v-if="promoForm.promo_type !== 'bogo'">
                    <label class="block text-[11px] text-indigo-900 mb-1">Discount %</label>
                    <div class="relative">
                      <input v-model.number="promoForm.percent" type="number" min="0" max="100" step="1" class="w-full h-9 pl-3 pr-8 text-sm border border-indigo-300 rounded ui-mono focus:border-indigo-500 focus:outline-none" />
                      <span class="absolute right-3 top-1/2 -translate-y-1/2 text-sm text-indigo-700 pointer-events-none">%</span>
                    </div>
                  </div>
                  <div v-if="promoForm.promo_type === 'coupon_sitewide'">
                    <label class="block text-[11px] text-indigo-900 mb-1">Coupon code</label>
                    <input v-model="promoForm.code" type="text" placeholder="LABORDAY20" class="w-full h-9 px-3 text-sm border border-indigo-300 rounded ui-mono uppercase focus:border-indigo-500 focus:outline-none" />
                  </div>
                  <div v-if="promoForm.promo_type === 'category'">
                    <label class="block text-[11px] text-indigo-900 mb-1">Category</label>
                    <select v-model="promoForm.product_category_id" class="w-full h-9 px-3 text-sm border border-indigo-300 rounded focus:border-indigo-500 focus:outline-none">
                      <option :value="null">— pick a compound category —</option>
                      <option v-for="c in categoryChoices" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                  </div>
                  <div v-if="promoForm.promo_type === 'bogo'" class="sm:col-span-2">
                    <label class="block text-[11px] text-indigo-900 mb-1">BOGO terms</label>
                    <textarea v-model="promoForm.terms" rows="2" placeholder="e.g. Buy 2 GLP-1 bottles, get 1 free. Automatic in cart." class="w-full px-3 py-2 text-sm border border-indigo-300 rounded focus:border-indigo-500 focus:outline-none"></textarea>
                  </div>
                  <div>
                    <label class="block text-[11px] text-indigo-900 mb-1">Starts <span class="text-indigo-700/70">(blank = now)</span></label>
                    <input v-model="promoForm.starts_at" type="datetime-local" class="w-full h-9 px-3 text-sm border border-indigo-300 rounded ui-mono focus:border-indigo-500 focus:outline-none" />
                  </div>
                  <div>
                    <label class="block text-[11px] text-indigo-900 mb-1">Ends <span class="text-indigo-700/70">(blank = ongoing)</span></label>
                    <input v-model="promoForm.ends_at" type="datetime-local" class="w-full h-9 px-3 text-sm border border-indigo-300 rounded ui-mono focus:border-indigo-500 focus:outline-none" />
                  </div>
                </div>
                <div class="flex items-center justify-between gap-3 flex-wrap">
                  <label class="flex items-center gap-2 text-[12px] text-indigo-900">
                    <input type="checkbox" v-model="promoForm.stacks_with_affiliate" class="w-4 h-4 accent-indigo-600" />
                    Stacks with affiliate code
                  </label>
                  <label class="flex items-center gap-2 text-[12px] text-indigo-900">
                    <input type="checkbox" v-model="promoForm.is_active" class="w-4 h-4 accent-indigo-600" />
                    Active
                  </label>
                  <div class="flex items-center gap-2 ml-auto">
                    <button type="button" @click="promoFormOpen = false" class="text-[12px] font-semibold text-indigo-800 hover:text-indigo-900 px-3 py-1.5">Cancel</button>
                    <button type="button" @click="savePromo" :disabled="!promoForm.title || (promoForm.promo_type !== 'bogo' && promoForm.percent == null) || (promoForm.promo_type === 'coupon_sitewide' && !promoForm.code) || (promoForm.promo_type === 'category' && !promoForm.product_category_id)" class="text-[12px] font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:bg-indigo-300 disabled:cursor-not-allowed px-4 py-1.5 rounded">{{ promoForm.id ? 'Save' : 'Add promotion' }}</button>
                  </div>
                </div>
              </div>
            </div>

            <FormField label="Banner Image URL" class="md:col-span-2">
              <input v-model="editForm.banner_image_url" type="url" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
          </FormSection>
          <!-- Review platform URLs — same use as onboarding form. Server
               imports reviews via these; no outbound links show on the
               public site. -->
          <FormSection title="Review Platforms" :columns="2">
            <FormField label="Trustpilot URL" hint="For review import only — no link to Trustpilot shown on our site">
              <input v-model="editForm.trustpilot_url" type="url" placeholder="https://www.trustpilot.com/review/…" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
            <FormField label="Google Reviews URL">
              <input v-model="editForm.google_reviews_url" type="url" placeholder="https://www.google.com/…" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
            <FormField label="Reviews.io URL">
              <input v-model="editForm.reviews_io_url" type="url" placeholder="https://www.reviews.io/company-reviews/store/…" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
          </FormSection>
          <FormSection title="Affiliate Tracking" :columns="2">
            <FormField label="Affiliate URL Template" hint="Placeholders: {product_url}, {slug}, {id}, {affiliate_tag}">
              <input v-model="editForm.affiliate_url_template" type="text" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] ui-mono focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" placeholder="https://vendor.com/{slug}?ref={affiliate_tag}" />
            </FormField>
            <FormField label="Affiliate Tag">
              <input v-model="editForm.affiliate_tag" type="text" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" placeholder="peptidemap" />
            </FormField>
          </FormSection>
        </div>

        <!-- INTEGRATION TAB -->
        <div v-show="activeTab === 'integration'">
          <!-- Private signup flag (vendor_settings.api_access_refused_at).
               It used to be a note appended to the public description. -->
          <div v-if="vendor?.settings?.api_access_refused_at" class="mb-6 px-4 py-3 bg-rose-50 border border-rose-200 text-rose-800 text-[13px]">
            <span class="font-semibold">Refused API access</span> at signup ({{ new Date(vendor.settings.api_access_refused_at).toLocaleDateString() }}): manual updates only. Only staff see this.
          </div>

          <!-- Find products automatically (Dec 2026): checks a store or a
               product list link and, when it finds products, points the
               daily import at them. Replaces custom setups per vendor. -->
          <FormSection v-if="vendor" title="Find products automatically" description="Paste the vendor's store address, or the link to a product list they sent (JSON, CSV, XML or a Google Sheet). We show what we can read; Import switches this vendor's daily import to it.">
            <CatalogCheck
              :check-url="`/admin/vendors/${vendor.id}/catalog-check`"
              :connect-url="`/admin/vendors/${vendor.id}/catalog-connect`"
              :initial-url="editForm.shop_url || ''"
              label="Store address or product list link"
              placeholder="store.com, or https://store.com/products.json"
              button-label="Check"
              connect-label="Import from here every day"
              :you="false"
              @connected="onCatalogConnected"
            />
          </FormSection>
          <FormSection title="Platform" :columns="2">
            <FormField label="E-Commerce Platform" hint="Select the vendor's store platform for automatic product sync">
              <select v-model="editForm.api_platform" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15">
                <option :value="null">None (manual only)</option>
                <option value="woocommerce">WooCommerce</option>
                <option value="medusa">Medusa</option>
                <option value="shopify">Shopify</option>
                <option value="custom">Custom API</option>
                <option value="page_scrape">Page Scraper</option>
              </select>
            </FormField>
            <FormField label="Store URL" hint="Base URL of the vendor's store">
              <input v-model="editForm.shop_url" type="url" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" placeholder="https://store.example.com" />
            </FormField>
          </FormSection>

          <!-- Colin 10/21 — expose feed_url so the admin can wire up any
               vendor whose data source is an XML / RSS / Google Shopping
               feed (VialVerse, Coastal, future PrestaShop vendors). The
               daily SyncVendorFeeds job pulls from vendor_settings.feed_url. -->
          <FormSection title="Product Feed">
            <FormField label="Feed URL" hint="Direct XML/RSS feed URL (e.g. Google Shopping, PrestaShop vvpartnerhub). Our daily sync (05:00 UTC) pulls prices + stock from here.">
              <input v-model="editForm.feed_url" type="url" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" placeholder="https://vendor.com/feed" />
            </FormField>
            <div v-if="editForm.feed_url" class="text-[12px] text-[color:var(--color-ink-muted)] mt-2">
              <template v-if="vendor?.settings?.feed_last_synced_at">
                Last synced: {{ new Date(vendor.settings.feed_last_synced_at).toLocaleString() }}
              </template>
              <template v-else>Never synced — first pull happens at 05:00 UTC (01:00 ET).</template>
            </div>
          </FormSection>

          <FormSection v-if="editForm.api_platform && editForm.api_platform !== 'page_scrape'" title="API Credentials">
            <FormField label="API Key" hint="Publishable key, consumer key, or access token. Stored encrypted.">
              <input v-model="editForm.api_key" type="password" autocomplete="off" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15 ui-mono" placeholder="Enter API key..." />
            </FormField>
            <FormField v-if="editForm.api_platform === 'woocommerce'" label="API Secret" hint="The consumer secret that comes with the key. Stored encrypted.">
              <input v-model="editForm.api_secret" type="password" autocomplete="off" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15 ui-mono" placeholder="Enter API secret..." />
            </FormField>
            <p class="text-[12px] text-[color:var(--color-ink-subtle)] mt-2">
              <span v-if="editForm.api_platform === 'woocommerce'">WooCommerce REST API key + secret (format: ck_xxx / cs_xxx). Saved values are never shown; a blank box keeps what is saved. Saving a new key or secret runs the import within a minute.</span>
              <span v-else-if="editForm.api_platform === 'medusa'">Medusa publishable API key (format: pk_xxx).</span>
              <span v-else-if="editForm.api_platform === 'shopify'">Shopify Admin API access token.</span>
              <span v-else>API key or access token for the vendor's API.</span>
            </p>
          </FormSection>

          <FormSection v-if="editForm.api_platform === 'page_scrape'" title="Page Scraper" description="Automatically fetches each product's page URL and extracts current prices, images, and stock status from the HTML.">
            <div class="bg-[color:var(--color-hairline-soft)] border border-[color:var(--color-hairline)] p-4 text-[13px] text-[color:var(--color-ink-muted)] space-y-2">
              <p>The page scraper will visit each product's URL and extract data using:</p>
              <ol class="list-decimal list-inside space-y-1 text-[12px]">
                <li>JSON-LD structured data (most reliable)</li>
                <li>Open Graph meta tags (og:image, og:title, product:price)</li>
                <li>Common HTML patterns as fallback</li>
              </ol>
              <p class="text-[12px] text-[color:var(--color-ink-subtle)]">Products need a valid product URL set. Images are pulled directly from product pages.</p>
            </div>
          </FormSection>

          <!-- Scraping Status -->
          <FormSection v-if="vendor" title="Scraping Status">
            <!-- Action buttons -->
            <div class="flex flex-wrap gap-2 mb-4">
              <button
                @click="triggerScrape"
                :disabled="scrapeLoading"
                class="h-9 px-4 text-[13px] font-semibold text-white bg-gradient-to-b from-[#5B5FE8] to-[#4338CA] shadow-sm hover:-translate-y-[0.5px] transition-all disabled:opacity-50 flex items-center gap-2"
              >
                <svg v-if="!scrapeLoading" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9"/></svg>
                <svg v-else class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.4 0 0 5.4 0 12h4z"/></svg>
                {{ scrapeLoading ? 'Running...' : 'Update Products' }}
              </button>
              <button
                @click="discoverProducts"
                :disabled="discoverLoading"
                class="h-9 px-4 text-[13px] font-semibold text-[color:var(--color-ink)] border border-[color:var(--color-hairline)] hover:border-[color:var(--color-ink-subtle)] transition-all disabled:opacity-50 flex items-center gap-2"
              >
                <svg v-if="!discoverLoading" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                <svg v-else class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.4 0 0 5.4 0 12h4z"/></svg>
                {{ discoverLoading ? 'Discovering...' : 'Discover Products' }}
              </button>
              <a
                v-if="editForm.api_platform === 'woocommerce' || !editForm.api_platform"
                :href="`/admin/vendors/${vendor?.id}/woo-connect`"
                class="h-9 px-4 text-[13px] font-semibold text-white bg-[#7F54B3] hover:bg-[#6B42A0] transition-all flex items-center gap-2"
              >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 007.54.54l3-3a5 5 0 00-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 00-7.54-.54l-3 3a5 5 0 007.07 7.07l1.71-1.71"/></svg>
                Connect WooCommerce
              </a>
            </div>

            <div v-if="scrapingStatus" class="space-y-4">
              <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="bg-[color:var(--color-hairline-soft)] border border-[color:var(--color-hairline)] p-3">
                  <div class="text-[10px] uppercase tracking-[0.08em] font-semibold text-[color:var(--color-ink-subtle)] mb-1">Status</div>
                  <div class="text-[14px] font-semibold" :class="scrapingStatus.enabled ? 'text-[color:var(--color-verified)]' : 'text-[color:var(--color-ink-muted)]'">{{ scrapingStatus.enabled ? 'Enabled' : 'Disabled' }}</div>
                </div>
                <div class="bg-[color:var(--color-hairline-soft)] border border-[color:var(--color-hairline)] p-3">
                  <div class="text-[10px] uppercase tracking-[0.08em] font-semibold text-[color:var(--color-ink-subtle)] mb-1">Last Run</div>
                  <div class="text-[13px] text-[color:var(--color-ink)] ui-mono">{{ scrapingStatus.last_run_at ? new Date(scrapingStatus.last_run_at).toLocaleDateString() : 'Never' }}</div>
                </div>
                <div class="bg-[color:var(--color-hairline-soft)] border border-[color:var(--color-hairline)] p-3">
                  <div class="text-[10px] uppercase tracking-[0.08em] font-semibold text-[color:var(--color-ink-subtle)] mb-1">Runs</div>
                  <div class="text-[14px] font-semibold text-[color:var(--color-ink)]">
                    <span class="text-[color:var(--color-verified)]">{{ scrapingStatus.success_count }}</span>
                    <span v-if="scrapingStatus.error_count" class="text-[color:var(--color-danger)]"> / {{ scrapingStatus.error_count }} errors</span>
                  </div>
                </div>
                <div class="bg-[color:var(--color-hairline-soft)] border border-[color:var(--color-hairline)] p-3">
                  <div class="text-[10px] uppercase tracking-[0.08em] font-semibold text-[color:var(--color-ink-subtle)] mb-1">Staged Products</div>
                  <div class="text-[14px] font-semibold text-[color:var(--color-ink)]">{{ scrapingStatus.staged_count }}</div>
                </div>
              </div>

              <div class="text-[13px] text-[color:var(--color-ink-muted)]">
                Importing with <span class="font-semibold text-[color:var(--color-ink)]">{{ importerLabel(scrapingStatus.type) }}</span>
                <span v-if="scrapingStatus.products_url"> from <span class="ui-mono break-all">{{ scrapingStatus.products_url }}</span></span>.
                <span v-if="scrapingStatus.next_run_at"> Next run {{ new Date(scrapingStatus.next_run_at).toLocaleString() }}.</span>
              </div>

              <div v-if="scrapingStatus.last_error" class="px-4 py-3 bg-[color:var(--color-danger-bg)] border border-red-200 text-[#991B1B] text-[13px]">
                <span class="font-semibold">Last error:</span> {{ scrapingStatus.last_error }}
              </div>

            </div>

            <div v-else class="text-[13px] text-[color:var(--color-ink-subtle)]">
              No scraping config yet. Save with a platform selected to create one, or click "Run Scrape Now" after saving.
            </div>
          </FormSection>

          <!-- "Prices checked" on the coupon page (agency spec, Dec 3 2026):
               the newest of the last import, the last sync run and the last
               check by hand. See App\Support\PriceCheck. -->
          <FormSection v-if="vendor" title="Prices checked">
            <p v-if="!priceCheck.ready" class="text-[13px] text-amber-800">Available after the pending database update.</p>
            <template v-else>
              <p class="text-[13px] text-[color:var(--color-ink)]">
                <template v-if="priceCheck.shown">The coupon page shows "Prices checked {{ priceCheck.shown }}", from {{ priceCheck.source }}.</template>
                <template v-else>The coupon page shows no "Prices checked" date: there is no record of a price check.</template>
              </p>
              <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div v-for="r in priceCheckRows" :key="r.label" class="bg-[color:var(--color-hairline-soft)] border border-[color:var(--color-hairline)] p-3">
                  <div class="text-[10px] uppercase tracking-[0.08em] font-semibold text-[color:var(--color-ink-subtle)] mb-1">{{ r.label }}</div>
                  <div class="text-[13px] text-[color:var(--color-ink)] ui-mono">{{ r.value || 'Never' }}</div>
                </div>
              </div>
              <div class="flex flex-wrap items-center gap-3">
                <button
                  type="button"
                  :disabled="priceCheckBusy"
                  @click="markPricesChecked"
                  class="h-9 px-4 text-[13px] font-semibold text-white bg-[color:var(--color-ink)] hover:opacity-90 transition-opacity disabled:opacity-50"
                >Prices checked today</button>
                <button
                  v-if="priceCheck.hand"
                  type="button"
                  :disabled="priceCheckBusy"
                  @click="removePriceCheck"
                  class="h-9 px-4 text-[13px] font-semibold text-[color:var(--color-ink)] border border-[color:var(--color-hairline)] hover:border-[color:var(--color-ink-subtle)] transition-colors disabled:opacity-50"
                >Remove check by hand</button>
              </div>
              <p class="text-[12px] text-[color:var(--color-ink-subtle)] leading-relaxed">
                Click "Prices checked today" only after checking every listed price against the {{ vendor.name }} site and fixing any that changed.
                For a vendor with no import or sync, changing a price here or in the vendor's dashboard also counts as a check.
              </p>
            </template>
          </FormSection>
        </div>

        <!-- SEO TAB -->
        <div v-show="activeTab === 'seo'">
          <FormSection title="Search Engine Optimization">
            <FormField label="Page Title">
              <input v-model="editForm.seo_page_title" type="text" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
            <FormField label="Meta Description">
              <textarea v-model="editForm.seo_description" rows="3" class="w-full px-3 py-2 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
          </FormSection>
          <FormSection title="Open Graph" :columns="2">
            <FormField label="OG Title">
              <input v-model="editForm.seo_og_title" type="text" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
            <FormField label="OG Image URL">
              <input v-model="editForm.seo_og_image" type="url" class="w-full h-10 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
            <FormField label="OG Description" class="md:col-span-2">
              <textarea v-model="editForm.seo_og_description" rows="2" class="w-full px-3 py-2 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15" />
            </FormField>
          </FormSection>
        </div>

      </form>

      <!-- PRODUCTS TAB -->
      <div v-show="activeTab === 'products'">
        <FormSection :title="`${(products || []).length} products listed`">
          <p v-if="!products || products.length === 0" class="text-sm text-[color:var(--color-ink-subtle)] py-4">No products imported yet.</p>
          <div v-else class="text-sm text-[color:var(--color-ink-muted)]">
            View and manage this vendor's products below. Use the Products section in the sidebar for bulk management.
          </div>
        </FormSection>
      </div>

      <!-- DANGER ZONE — visible on every tab so it's always reachable -->
      <div v-if="vendor" class="mt-10 border border-[#FECACA] bg-[#FEF2F2] p-5">
        <div class="flex items-start justify-between gap-4">
          <div>
            <h3 class="text-sm font-semibold text-[#991B1B]">Delete vendor</h3>
            <p class="mt-1 text-[13px] text-[#7F1D1D]">
              Permanently removes the brand, all
              {{ (products || []).length }} product{{ (products || []).length === 1 ? '' : 's' }},
              vendor settings, reviews, scraping config, click logs, banners, and the owning user account.
              The email <span class="ui-mono">{{ loginEmail || vendor.contact_email || vendor.email || '—' }}</span> will be freed up for future signups. This cannot be undone.
            </p>
          </div>
          <button
            type="button"
            @click="confirmDeleteVendor"
            class="h-9 px-4 text-[13px] font-semibold text-white bg-[#DC2626] hover:bg-[#B91C1C] flex-shrink-0 transition-colors"
          >
            Delete vendor
          </button>
        </div>
      </div>

    </FormPage>
  </AdminLayout>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue'
import { useForm, usePage, Link, router } from '@inertiajs/vue3'
import AdminLayout from './Layout.vue'
import FormPage from '@/components/admin/FormPage.vue'
import FormSection from '@/components/admin/FormSection.vue'
import FormField from '@/components/admin/FormField.vue'
import UspPicker from '@/components/UspPicker.vue'
import CatalogCheck from '@/components/CatalogCheck.vue'
import VendorLoginEmail from '@/components/admin/VendorLoginEmail.vue'
import { groupLocationsByRegion } from '@/data/locationRegions'
import { useAdminLoading } from '../../composables/useAdminLoading'
import { coaSizeErrors, kbToMb } from '@/utils/coaUpload'
import { useToast as useVueToastification } from 'vue-toastification'

// Only use toast for manual error messages
// Success messages are handled automatically by Layout component via flash messages
const toast = useVueToastification()
const toastError = (message) => toast.error(message, { timeout: 4000 })

const props = defineProps({
  vendor: Object,
  products: {
    type: Array,
    default: () => []
  },
  locations: {
    type: Array,
    default: () => []
  },
  scrapingStatus: {
    type: Object,
    default: null,
  },
  promotions: {
    type: Array,
    default: () => [],
  },
  promotionTypes: {
    type: Object,
    default: () => ({}),
  },
  categoryChoices: {
    type: Array,
    default: () => [],
  },
  activeBadges: {
    type: Array,
    default: () => [],
  },
  // COA screenshots for /coupon/{slug}: { id, compound, lab, purity, tested_on, tested_on_label, image_url }.
  coas: {
    type: Array,
    default: () => [],
  },
  // Largest COA upload in KB, first-page picture included (CoaUpload::MAX_KB).
  coaMaxKb: {
    type: Number,
    default: 4608,
  },
  // [{ id, label }]: the vendor's listings, once a COA can name one.
  coaProducts: {
    type: Array,
    default: () => [],
  },
  // City and region need the Dec 2026 vendor-submissions migration.
  submissionsReady: {
    type: Boolean,
    default: false,
  },
  // "Prices checked" on the coupon page: { ready, shown, source, imported,
  // synced, hand }, dates as 'Dec 3, 2026' or null (PriceCheck::stateFor).
  priceCheck: {
    type: Object,
    default: () => ({ ready: false }),
  },
})

// The email the vendor signs in with. The Contact tab can change it
// (VendorLoginEmail), and the delete warning names it.
const loginEmail = ref(props.vendor?.login_email || '')

// --- Admin-force trust badges (Colin PMAP Sep 16) --------------------
const activeBadgesLocal = ref([...(props.activeBadges || [])])
function hasBadge(type) {
  return activeBadgesLocal.value.includes(type)
}
function toggleBadge(type) {
  if (!props.vendor) return
  const isGranting = !hasBadge(type)
  if (!isGranting && !confirm('Revoke this badge?')) return
  const form = useForm({
    _token: usePage().props.csrf_token,
    type,
    granted: isGranting,
  })
  form.post(`/admin/vendors/${props.vendor.id}/certification-badge`, {
    preserveScroll: true,
    onSuccess: () => {
      if (isGranting) activeBadgesLocal.value.push(type)
      else activeBadgesLocal.value = activeBadgesLocal.value.filter(t => t !== type)
    },
    onError: () => toastError('Badge toggle failed.'),
  })
}
watch(() => props.activeBadges, (v) => { activeBadgesLocal.value = [...(v || [])] })
// --------------------------------------------------------------------

// --- Stackable promotions (PMAP #3) ---------------------------------
const promotions = ref([...(props.promotions || [])])
const promotionTypes = ref({ ...(props.promotionTypes || {}) })
const categoryChoices = ref([...(props.categoryChoices || [])])
const promoFormOpen = ref(false)
const promoForm = reactive({
  id: null,
  promo_type: 'nocode_sitewide',
  title: '',
  description: '',
  percent: null,
  code: '',
  product_category_id: null,
  terms: '',
  stacks_with_affiliate: true,
  starts_at: '',
  ends_at: '',
  is_active: true,
})

function openPromoForm(existing) {
  if (existing) {
    // Editing — preload every field. Datetime inputs need the local
    // YYYY-MM-DDTHH:MM shape, so trim the ISO string.
    Object.assign(promoForm, {
      id: existing.id,
      promo_type: existing.promo_type,
      title: existing.title ?? '',
      description: existing.description ?? '',
      percent: existing.percent,
      code: existing.code ?? '',
      product_category_id: existing.product_category_id,
      terms: existing.terms ?? '',
      stacks_with_affiliate: !!existing.stacks_with_affiliate,
      starts_at: existing.starts_at ? existing.starts_at.slice(0, 16) : '',
      ends_at: existing.ends_at ? existing.ends_at.slice(0, 16) : '',
      is_active: !!existing.is_active,
    })
  } else {
    Object.assign(promoForm, {
      id: null,
      promo_type: 'nocode_sitewide',
      title: '',
      description: '',
      percent: null,
      code: '',
      product_category_id: null,
      terms: '',
      stacks_with_affiliate: true,
      starts_at: '',
      ends_at: '',
      is_active: true,
    })
  }
  promoFormOpen.value = true
}

function savePromo() {
  if (!props.vendor) return
  const form = useForm({
    _token: usePage().props.csrf_token,
    promo_type: promoForm.promo_type,
    title: promoForm.title,
    description: promoForm.description || null,
    percent: promoForm.percent,
    code: promoForm.code || null,
    product_category_id: promoForm.product_category_id,
    terms: promoForm.terms || null,
    stacks_with_affiliate: promoForm.stacks_with_affiliate,
    starts_at: promoForm.starts_at || null,
    ends_at: promoForm.ends_at || null,
    is_active: promoForm.is_active,
  })
  const url = promoForm.id
    ? `/admin/vendors/${props.vendor.id}/promotions/${promoForm.id}`
    : `/admin/vendors/${props.vendor.id}/promotions`
  form.post(url, {
    preserveScroll: true,
    onSuccess: () => { promoFormOpen.value = false; router.reload({ only: ['promotions'] }) },
    onError: () => toastError('Promotion save failed — check the form.'),
  })
}

function deletePromo(p) {
  if (!props.vendor || !p?.id) return
  if (!confirm(`Remove promo "${p.title}"?`)) return
  const form = useForm({ _token: usePage().props.csrf_token })
  form.delete(`/admin/vendors/${props.vendor.id}/promotions/${p.id}`, {
    preserveScroll: true,
    onSuccess: () => { router.reload({ only: ['promotions'] }) },
    onError: () => toastError('Promo delete failed.'),
  })
}

// Keep local promotions ref in sync when props update after a reload.
watch(() => props.promotions, (v) => { promotions.value = [...(v || [])] })
// --------------------------------------------------------------------

// --- COAs on the coupon page (Dec 2026) ------------------------------
const coas = ref([...(props.coas || [])])
watch(() => props.coas, (v) => { coas.value = [...(v || [])] })
const coaFileInput = ref(null)
const coaThumbInput = ref(null)
const coaForm = useForm({ file: null, thumbnail: null, compound: '', lab: '', purity: '', tested_on: '', product_id: '', batch: '' })
const coaError = computed(() => {
  const e = coaForm.errors
  return e.file || e.thumbnail || e.compound || e.lab || e.purity || e.tested_on || e.product_id || e.batch || ''
})
const coaProducts = computed(() => props.coaProducts || [])
const coaProductLabels = computed(() => Object.fromEntries(coaProducts.value.map((p) => [String(p.id), p.label])))

function coaProductLabel(id) {
  return coaProductLabels.value[String(id)] || ''
}

// Picking a listing fills "Compound and size" when it is still empty.
function onCoaProduct() {
  if (coaForm.product_id && !coaForm.compound.trim()) {
    coaForm.compound = coaProductLabel(coaForm.product_id).slice(0, 120)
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

function uploadCoa() {
  if (!props.vendor || !coaForm.file || !coaForm.compound.trim()) return
  if (!checkCoaSize()) return
  coaForm
    .transform((data) => ({ ...data, _token: usePage().props.csrf_token }))
    .post(`/admin/vendors/${props.vendor.id}/coas`, {
      forceFormData: true,
      preserveScroll: true,
      onSuccess: () => {
        coaForm.reset()
        if (coaFileInput.value) coaFileInput.value.value = ''
        if (coaThumbInput.value) coaThumbInput.value.value = ''
        router.reload({ only: ['coas'] })
      },
      onError: () => toastError('COA upload failed. Check the file and fields.'),
    })
}

function deleteCoa(c) {
  if (!props.vendor || !c?.id) return
  if (!confirm(`Remove the ${c.compound} COA?`)) return
  const form = useForm({ _token: usePage().props.csrf_token })
  form.delete(`/admin/vendors/${props.vendor.id}/coas/${c.id}`, {
    preserveScroll: true,
    onSuccess: () => { router.reload({ only: ['coas'] }) },
    onError: () => toastError('COA delete failed.'),
  })
}
// --------------------------------------------------------------------


const activeTab = ref('general')
const justSaved = ref(false)
const scrapeLoading = ref(false)
const discoverLoading = ref(false)

// "Find products automatically": refresh the import status after connecting.
function onCatalogConnected() {
  router.reload({ only: ['scrapingStatus', 'vendor'], preserveScroll: true })
}

const IMPORTERS = {
  woo_api: 'the WooCommerce API (key)',
  woo_store: 'the WooCommerce store (no key)',
  json_feed: 'a product list',
  json_ld: 'product pages',
  xml_feed: 'an XML feed',
  medusa_store: 'the Medusa store',
  bigcommerce: 'the BigCommerce store',
  page_scrape: 'the page scraper',
  css_scrape: 'the page scraper',
}
function importerLabel(type) {
  return IMPORTERS[type] || type || 'nothing yet'
}

function triggerScrape() {
  if (!props.vendor) return
  scrapeLoading.value = true
  router.post(`/admin/vendors/${props.vendor.id}/scrape`, { _token: usePage().props.csrf_token }, {
    preserveScroll: true,
    onFinish: () => { scrapeLoading.value = false },
  })
}

function discoverProducts() {
  if (!props.vendor) return
  discoverLoading.value = true
  router.post(`/admin/vendors/${props.vendor.id}/discover-products`, { _token: usePage().props.csrf_token }, {
    preserveScroll: true,
    onFinish: () => { discoverLoading.value = false },
  })
}

// --- "Prices checked" on the coupon page (agency spec, Dec 3 2026) -----
const priceCheckBusy = ref(false)
const priceCheckRows = computed(() => [
  { label: 'Last import', value: props.priceCheck?.imported },
  { label: 'Last sync run', value: props.priceCheck?.synced },
  { label: 'Checked by hand', value: props.priceCheck?.hand },
])

function sendPriceCheck(method) {
  if (!props.vendor) return
  priceCheckBusy.value = true
  // preserveState keeps this tab open and any unsaved edits in the form.
  router.visit(`/admin/vendors/${props.vendor.id}/prices-checked`, {
    method,
    data: { _token: usePage().props.csrf_token },
    preserveScroll: true,
    preserveState: true,
    onFinish: () => { priceCheckBusy.value = false },
  })
}

function markPricesChecked() {
  sendPriceCheck('post')
}

function removePriceCheck() {
  if (!confirm('Remove the check by hand? The coupon page then dates its prices by the last import or sync, or shows no date.')) return
  sendPriceCheck('delete')
}
// --------------------------------------------------------------------

const bannerPreview = ref(null)
const logoPreview = ref(null)
const cacheBuster = ref(Date.now())

// Reactive computed properties for current image URLs
const currentBannerUrl = computed(() => {
  return props.vendor?.settings?.banner_url || ''
})

const currentLogoUrl = computed(() => {
  return props.vendor?.settings?.logo_url || ''
})

// Reactive computed property for products
const currentProducts = computed(() => {
  return props.products || []
})

const productSearchValue = ref('')
const productSearchField = ['name']

const productHeaders = [
  { text: 'Image', value: 'image_url', sortable: false },
  { text: 'Name', value: 'name', sortable: true },
  { text: 'Price', value: 'price', sortable: true },
  { text: 'Discount Price', value: 'discount_price', sortable: true },
  { text: 'Second Price', value: 'second_price', sortable: true },
  { text: 'Product URL', value: 'product_url', sortable: false },
  { text: 'Actions', value: 'actions', sortable: false }
]

const editForm = useForm({
  name: props.vendor?.name || '',
  email: props.vendor?.email || '',
  description: props.vendor?.settings?.description || '',
  contact_email: props.vendor?.settings?.contact_email || '',
  phone_number: props.vendor?.settings?.phone_number || '',
  location_id: props.vendor?.settings?.location_id || null,
  location: props.vendor?.location || '',
  // Multi-select: which countries this vendor ships to. Backend syncs the
  // vendor_ships_to_locations pivot on save. Backfilled from HQ location
  // for existing vendors so no filter regressions.
  ships_to_ids: Array.isArray(props.vendor?.settings?.ships_to_ids)
    ? props.vendor.settings.ships_to_ids.slice()
    : [],
  shop_url: props.vendor?.settings?.shop_url || '',
  feed_url: props.vendor?.settings?.feed_url || '',
  founded_year: props.vendor?.settings?.founded_year || null,
  city: props.vendor?.settings?.city || '',
  region: props.vendor?.settings?.region || '',
  coupon_code: props.vendor?.settings?.coupon_code || '',
  coupon_discount_percent: props.vendor?.settings?.coupon_discount_percent ?? null,
  trustpilot_url: props.vendor?.settings?.trustpilot_url || '',
  google_reviews_url: props.vendor?.settings?.google_reviews_url || '',
  reviews_io_url: props.vendor?.settings?.reviews_io_url || '',
  pepreviewpro_url: props.vendor?.settings?.pepreviewpro_url || '',
  // Boost state — mirrored from server. Not submitted with the main
  // form; the boost has its own POST endpoint.
  coupon_boost_active: props.vendor?.settings?.coupon_boost_active ?? false,
  coupon_boost_scheduled: props.vendor?.settings?.coupon_boost_scheduled ?? false,
  coupon_boost_percent: props.vendor?.settings?.coupon_boost_percent ?? null,
  coupon_boost_code: props.vendor?.settings?.coupon_boost_code ?? null,
  coupon_code_previous: props.vendor?.settings?.coupon_code_previous ?? null,
  coupon_boost_starts_at: props.vendor?.settings?.coupon_boost_starts_at ?? null,
  coupon_boost_expires_at: props.vendor?.settings?.coupon_boost_expires_at ?? null,
  coupon_discount_previous_percent: props.vendor?.settings?.coupon_discount_previous_percent ?? null,
  referral_url: props.vendor?.settings?.referral_url || '',
  shipping_info: props.vendor?.settings?.shipping_info || '',
  return_policy: props.vendor?.settings?.return_policy || '',
  manufacturing_notes: props.vendor?.settings?.manufacturing_notes || '',
  independent_testing_notes: props.vendor?.settings?.independent_testing_notes || '',
  business_hours: props.vendor?.settings?.business_hours || '',
  banner_image_url: props.vendor?.settings?.banner_image_url || '',
  top_vendor: props.vendor?.settings?.top_vendor || false,
  featured: props.vendor?.settings?.featured || false,
  is_partner: props.vendor?.settings?.is_partner || false,
  payment_methods: props.vendor?.settings?.payment_methods || [],
  usps: props.vendor?.settings?.usps || [],
  banner: null,
  logo: null,
  is_active: props.vendor?.is_active ?? false,
  affiliate_url_template: props.vendor?.affiliate_url_template || '',
  affiliate_tag: props.vendor?.affiliate_tag || '',
  api_platform: props.vendor?.settings?.api_platform || null,
  api_key: '', // never pre-filled for security — blank means "don't change"
  api_secret: '', // WooCommerce consumer secret; write-only like api_key
  _token: usePage().props.csrf_token
})

// Watch for props changes and update form data
watch(() => props.vendor, (newVendor) => {
  console.log('Vendor data changed:', newVendor);
  if (newVendor) {
    editForm.name = newVendor.name || ''
    editForm.email = newVendor.email || ''
    editForm.description = newVendor.settings?.description || ''
    editForm.contact_email = newVendor.settings?.contact_email || ''
    editForm.phone_number = newVendor.settings?.phone_number || ''
    editForm.location_id = newVendor.settings?.location_id || null
    editForm.shop_url = newVendor.settings?.shop_url || ''
    editForm.feed_url = newVendor.settings?.feed_url || ''
    editForm.founded_year = newVendor.settings?.founded_year || null
    editForm.city = newVendor.settings?.city || ''
    editForm.region = newVendor.settings?.region || ''
    editForm.coupon_code = newVendor.settings?.coupon_code || ''
    editForm.coupon_discount_percent = newVendor.settings?.coupon_discount_percent ?? null
    // Boost state comes back from the server after a launch, cancel or
    // save, so the panel shows what is stored, not a local guess.
    editForm.coupon_boost_active = newVendor.settings?.coupon_boost_active ?? false
    editForm.coupon_boost_scheduled = newVendor.settings?.coupon_boost_scheduled ?? false
    editForm.coupon_boost_percent = newVendor.settings?.coupon_boost_percent ?? null
    editForm.coupon_boost_code = newVendor.settings?.coupon_boost_code ?? null
    editForm.coupon_code_previous = newVendor.settings?.coupon_code_previous ?? null
    editForm.coupon_boost_starts_at = newVendor.settings?.coupon_boost_starts_at ?? null
    editForm.coupon_boost_expires_at = newVendor.settings?.coupon_boost_expires_at ?? null
    editForm.coupon_discount_previous_percent = newVendor.settings?.coupon_discount_previous_percent ?? null
    editForm.referral_url = newVendor.settings?.referral_url || ''
    editForm.shipping_info = newVendor.settings?.shipping_info || ''
    editForm.return_policy = newVendor.settings?.return_policy || ''
    editForm.business_hours = newVendor.settings?.business_hours || ''
    editForm.banner_image_url = newVendor.settings?.banner_image_url || ''
    editForm.top_vendor = newVendor.settings?.top_vendor || false
    editForm.featured = newVendor.settings?.featured || false
    editForm.is_partner = newVendor.settings?.is_partner || false
    editForm.payment_methods = newVendor.settings?.payment_methods || []
    editForm.is_active = newVendor.is_active ?? false
    editForm.affiliate_url_template = newVendor.affiliate_url_template || ''
    editForm.affiliate_tag = newVendor.affiliate_tag || ''
    editForm.banner_url = newVendor.settings?.banner_url || ''
    editForm.logo_url = newVendor.settings?.logo_url || ''
  }
}, { deep: true })

function handleFileChange(event, field) {
  const file = event.target.files[0]
  if (file) {
    editForm[field] = file
    const reader = new FileReader()
    reader.onload = e => {
      if (field === 'banner') bannerPreview.value = e.target.result
      if (field === 'logo') logoPreview.value = e.target.result
    }
    reader.readAsDataURL(file)
  }
}

function toggleShipsTo(id) {
  const idx = editForm.ships_to_ids.indexOf(id)
  if (idx >= 0) editForm.ships_to_ids.splice(idx, 1)
  else editForm.ships_to_ids.push(id)
}

// Region grouping + search — Colin PMAP Sep 30 (#10a).
const shipsToSearch = ref('')
const shipsToGroups = computed(() =>
  groupLocationsByRegion(props.locations || [], shipsToSearch.value)
)
function regionAllSelected(group) {
  return group.countries.every((c) => editForm.ships_to_ids.includes(c.id))
}
function toggleShipsToRegion(group) {
  const allSelected = regionAllSelected(group)
  const set = new Set(editForm.ships_to_ids)
  for (const c of group.countries) {
    if (allSelected) set.delete(c.id)
    else set.add(c.id)
  }
  editForm.ships_to_ids = Array.from(set)
}

// --- Coupon boost handlers ------------------------------------------
const boostForm = reactive({ percent: null, starts_at: '', expires_at: '', code: '' })
const boostQuickDurations = [
  { hours: 24,  label: '24h' },
  { hours: 72,  label: '3 days' },
  { hours: 168, label: '1 week' },
  { hours: 336, label: '2 weeks' },
]
function setBoostDuration(hours) {
  // Format N-hours-from-now as ET wall-clock (Colin/Julia Sep 22) so
  // the quick-duration buttons match the server's parse timezone
  // regardless of what timezone the admin's browser is in.
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'America/New_York',
    year: 'numeric', month: '2-digit', day: '2-digit',
    hour: '2-digit', minute: '2-digit', hour12: false,
  }).formatToParts(new Date(Date.now() + hours * 3600 * 1000))
  const g = (t) => parts.find(p => p.type === t)?.value || '00'
  boostForm.expires_at = `${g('year')}-${g('month')}-${g('day')}T${g('hour')}:${g('minute')}`
}
// Distinguish auto-expired ("Ended") from manually deactivated
// ("Paused") — Julia Sep 30 flagged that expired promos were
// showing as "Paused". Ended = past ends_at. Paused = manually
// flipped off (still-future or open-ended end).
function promoStatus(p) {
  if (!p || p.is_active) return 'active'
  if (p.ends_at && new Date(p.ends_at) <= new Date()) return 'ended'
  return 'paused'
}

function formatBoostExpiry(iso) {
  if (!iso) return ''
  // Colin/Julia Sep 22 — display in EST/EDT across the board, no
  // matter where the admin is browsing from. Matches the server-side
  // parse timezone so "typed 11:59 PM" reads back as "11:59 PM ET"
  // in every panel.
  return new Date(iso).toLocaleString('en-US', {
    timeZone: 'America/New_York',
    month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'short',
  })
}
// What the vendor shows once the boost ends: its own % and code, saved
// when the boost went live. "no coupon" for a vendor without one.
const boostRevertsTo = computed(() => {
  const pct = editForm.coupon_discount_previous_percent
  const code = editForm.coupon_boost_code ? editForm.coupon_code_previous : editForm.coupon_code
  const parts = []
  if (pct !== null && pct !== undefined && pct !== '') parts.push(`${pct}%`)
  if (code) parts.push(String(code).toUpperCase())
  return parts.length ? parts.join(' / ') : 'no coupon'
})
function applyCouponBoost() {
  if (!props.vendor || !boostForm.percent || !boostForm.expires_at) return
  const normalizedCode = boostForm.code ? boostForm.code.trim().toUpperCase() : ''
  const form = useForm({
    _token: usePage().props.csrf_token,
    boost_percent: boostForm.percent,
    starts_at: boostForm.starts_at || null,
    expires_at: boostForm.expires_at,
    boost_code: normalizedCode || null,
  })
  form.post(`/admin/vendors/${props.vendor.id}/coupon-boost`, {
    preserveScroll: true,
    onSuccess: () => {
      // The panel switches to the Active / Scheduled card from the
      // fresh vendor props (see the watcher above).
      boostForm.percent = null
      boostForm.starts_at = ''
      boostForm.expires_at = ''
      boostForm.code = ''
    },
    onError: () => toastError('Boost failed — check the form and try again.'),
  })
}
function cancelCouponBoost() {
  if (!props.vendor) return
  if (!confirm('Cancel the boost now and revert to the previous %?')) return
  const form = useForm({ _token: usePage().props.csrf_token })
  // The fresh vendor props put the panel back in the input state (see
  // the watcher above).
  form.delete(`/admin/vendors/${props.vendor.id}/coupon-boost`, {
    preserveScroll: true,
    onError: () => toastError('Cancel failed.'),
  })
}
// --------------------------------------------------------------------

function submitEditVendor() {
  if (props.vendor) {
    // Update existing vendor
    editForm._token = usePage().props.csrf_token
    editForm.post(`/admin/vendors/${props.vendor.id}`, {
      forceFormData: true,
      preserveState: true,
      preserveScroll: true,
      onSuccess: () => {
        justSaved.value = true
        setTimeout(() => justSaved.value = false, 3000)
        bannerPreview.value = null
        logoPreview.value = null
        cacheBuster.value = Date.now()
        const fileInputs = document.querySelectorAll('input[type="file"]')
        fileInputs.forEach(input => input.value = '')
      },
      onError: (errors) => {
        if (errors && Object.keys(errors).length > 0) {
          toastError('Please fix the errors and try again.')
        }
      },
    })
  } else {
    // Create new vendor
    editForm._token = usePage().props.csrf_token
    editForm.post('/admin/vendors', {
      forceFormData: true,
      onSuccess: () => {
        router.visit('/admin/vendors')
      },
      onError: (errors) => {
        if (errors && Object.keys(errors).length > 0) {
          toastError('Please fix the errors and try again.')
        }
      }
    })
  }
}

// XML Import logic
const importFileForm = useForm({
  file: null,
  _token: usePage().props.csrf_token
})
const importUrlForm = useForm({
  url: '',
  _token: usePage().props.csrf_token
})

function handleImportFileSelect(event) {
  const file = event.target.files[0]
  if (file) {
    importFileForm.file = file
  }
}

function importFromFile() {
  importFileForm.post(`/admin/vendors/${props.vendor.id}/products/import`, {
    forceFormData: true,
    onSuccess: () => {
      importFileForm.file = null
      // Clear file input
      const fileInput = document.querySelector('input[accept=".xml"]')
      if (fileInput) fileInput.value = ''
      router.reload()
    },
    onError: () => {
      console.log('File import failed')
    }
  })
}

function importFromUrl() {
  importUrlForm.post(`/admin/vendors/${props.vendor.id}/products/import-url`, {
    onSuccess: () => {
      importUrlForm.url = ''
      router.reload()
    },
    onError: () => {
      console.log('URL import failed')
    }
  })
}

const { setLoading } = useAdminLoading()
const importShopUrlMessage = ref('')
const importShopUrlSuccess = ref(false)

function importFromShopUrl() {
  setLoading(true, 'Importing products, please wait...')
  importShopUrlMessage.value = ''
  importShopUrlSuccess.value = false
  router.post(
    `/admin/vendors/${props.vendor.id}/import-shop-url`,
    { _token: usePage().props.csrf_token },
    {
      forceFormData: true,
      onSuccess: () => {
        setLoading(false)
        importShopUrlSuccess.value = true
        importShopUrlMessage.value = 'Import Completed'
      },
      onError: (err) => {
        setLoading(false)
        importShopUrlSuccess.value = false
        importShopUrlMessage.value = 'Import failed'
      },
      onFinish: () => {
        setLoading(false)
      }
    }
  )
}

function confirmDeleteVendor() {
  if (!props.vendor) return
  const name = props.vendor.name || 'this vendor'
  const productCount = (props.products || []).length
  const msg = `Delete ${name}?\n\n` +
    `This permanently removes:\n` +
    `  • The brand and storefront\n` +
    `  • ${productCount} product${productCount === 1 ? '' : 's'}\n` +
    `  • Vendor settings, reviews, scraping config, click logs\n` +
    `  • The owning user account (email will be freed)\n\n` +
    `This cannot be undone. Continue?`
  if (!confirm(msg)) return
  const form = useForm({ _token: usePage().props.csrf_token })
  form.delete(`/admin/vendors/${props.vendor.id}`, {
    onError: () => toastError('Failed to delete vendor. Please try again.'),
  })
}

function deleteProduct(productId) {
  if (confirm('Are you sure you want to delete this product?')) {
    const deleteForm = useForm({ _token: usePage().props.csrf_token })
    deleteForm.delete(`/admin/vendors/${props.vendor.id}/products/${productId}`, {
      onSuccess: () => {
        // Toast will be shown automatically from flash message
        router.reload()
      },
      onError: () => {
        toastError('Failed to delete product. Please try again.')
      }
    })
  }
}

function slugify(text) {
  return text
    .toString()
    .toLowerCase()
    .replace(/\s+/g, '-')           // Replace spaces with -
    .replace(/[^\w\-]+/g, '')      // Remove all non-word chars
    .replace(/\-\-+/g, '-')        // Replace multiple - with single -
    .replace(/^-+/, '')              // Trim - from start of text
    .replace(/-+$/, '');             // Trim - from end of text
}
</script> 