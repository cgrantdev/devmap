<template>
  <AdminLayout>
    <PageHeader :title="`Coupon page: ${brand.name}`" :subtitle="brand.url">
      <template #actions>
        <Link href="/admin/seo/coupons" class="text-[13px] text-[color:var(--color-ink-muted)] hover:text-[color:var(--color-ink)]">← Coupon SEO</Link>
      </template>
    </PageHeader>

    <div class="max-w-3xl mx-auto px-6 py-6">
      <p v-if="!ready" class="mb-6 px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-[13px] text-amber-900">
        Coupon page editing turns on after the pending database update. The fields are read-only until then.
      </p>
      <p v-else-if="!brand.live" class="mb-6 px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-[13px] text-amber-900">
        This vendor has no coupon code right now, so the page is offline. Copy saved here shows once it has one again.
      </p>
      <p class="mb-6 text-[13px] text-[color:var(--color-ink-muted)]">
        Code <span class="ui-mono font-semibold text-[color:var(--color-ink)]">{{ brand.code || '—' }}</span>. Anything you fill in replaces that part of the page; blank fields keep the default shown in grey.
      </p>

      <!-- "Code last verified" on the page. Its own form, so saving it
           leaves unsaved copy below as it is. -->
      <div class="mb-6 bg-white rounded-xl border border-[color:var(--color-hairline)] p-6 space-y-3">
        <h2 class="text-sm font-semibold text-[color:var(--color-ink)]">Code last verified</h2>
        <p class="text-[12px] text-[color:var(--color-ink-muted)] leading-relaxed">
          Enter a date only after applying <span class="ui-mono font-semibold text-[color:var(--color-ink)]">{{ brand.code || 'the code' }}</span> at the {{ brand.name }} checkout and seeing the discount.
          The page shows "Code last verified" with this date for {{ codeCheck.days }} days. It hides sooner if the code changes.
        </p>
        <p v-if="!codeCheck.ready" class="text-[12px] text-amber-800">Available after the pending database update.</p>
        <template v-else>
          <p class="text-[12px]" :class="checkStatus.tone">{{ checkStatus.text }}</p>
          <form @submit.prevent="saveCheck(check.verified_on)" class="flex flex-wrap items-end gap-3">
            <div>
              <label for="code-verified-on" class="block text-[11px] font-medium text-[color:var(--color-ink-muted)] mb-1">Day you checked the code</label>
              <input
                id="code-verified-on"
                v-model="check.verified_on"
                type="date"
                :max="todayLocal"
                :disabled="!brand.live"
                :class="['ui-input w-auto', check.errors.verified_on ? 'border-red-500' : '']"
              />
            </div>
            <button
              type="button"
              :disabled="!brand.live"
              @click="check.verified_on = todayLocal"
              class="h-[38px] text-[12px] font-medium text-[color:var(--color-ink-muted)] hover:text-[color:var(--color-ink)] disabled:opacity-40"
            >Today</button>
            <button
              type="submit"
              :disabled="check.processing || !brand.live || !check.verified_on"
              class="bg-[color:var(--color-ink)] text-white rounded-lg px-4 py-2 text-sm font-semibold disabled:opacity-40"
            >{{ check.processing ? 'Saving…' : 'Save date' }}</button>
            <button
              v-if="codeCheck.date"
              type="button"
              :disabled="check.processing"
              @click="saveCheck(null)"
              class="rounded-lg border border-[color:var(--color-hairline)] px-4 py-2 text-sm font-semibold text-[color:var(--color-ink)] disabled:opacity-40"
            >Clear</button>
            <span v-if="checkSavedAt" class="self-center text-[12px] text-emerald-700">Saved {{ checkSavedAt }}</span>
          </form>
          <p v-if="check.errors.verified_on" class="text-[12px] text-red-600">{{ check.errors.verified_on }}</p>
        </template>
      </div>

      <!-- "Prices checked" on the page, read only: the Peptidemap team
           records checks by hand on the vendor's admin page. -->
      <div v-if="priceCheck.ready" class="mb-6 bg-white rounded-xl border border-[color:var(--color-hairline)] p-6 space-y-2">
        <h2 class="text-sm font-semibold text-[color:var(--color-ink)]">Prices checked</h2>
        <p class="text-[12px] text-[color:var(--color-ink-muted)] leading-relaxed">
          <template v-if="priceCheck.shown">The page shows "Prices checked {{ priceCheck.shown }}", from {{ priceCheck.source }}.</template>
          <template v-else>The page shows no "Prices checked" date: there is no record of a price check for {{ brand.name }}.</template>
          The date is the newest of the last catalog import, the last run of the vendor's own sync, and the last check by hand, which the Peptidemap team records after checking every price.
        </p>
      </div>

      <form @submit.prevent="submit" class="space-y-6">
        <div class="bg-white rounded-xl border border-[color:var(--color-hairline)] p-6 space-y-4">
          <h2 class="text-sm font-semibold text-[color:var(--color-ink)]">Search snippet</h2>
          <div>
            <label for="coupon-title" class="block text-[11px] font-medium text-[color:var(--color-ink-muted)] mb-1">Page title <span class="text-[color:var(--color-ink-subtle)]">({{ form.title.length }} / 60 ideal)</span></label>
            <input id="coupon-title" v-model="form.title" maxlength="255" :disabled="!ready" :placeholder="defaults.title" :class="['ui-input', form.errors.title ? 'border-red-500' : '']" />
            <p v-if="form.errors.title" class="mt-1 text-[12px] text-red-600">{{ form.errors.title }}</p>
          </div>
          <div>
            <label for="coupon-meta" class="block text-[11px] font-medium text-[color:var(--color-ink-muted)] mb-1">Meta description <span class="text-[color:var(--color-ink-subtle)]">({{ form.meta_description.length }} / 160 ideal, 500 max)</span></label>
            <textarea id="coupon-meta" v-model="form.meta_description" rows="3" maxlength="500" :disabled="!ready" :placeholder="defaults.meta_description" :class="['ui-input', form.errors.meta_description ? 'border-red-500' : '']"></textarea>
            <p v-if="form.errors.meta_description" class="mt-1 text-[12px] text-red-600">{{ form.errors.meta_description }}</p>
          </div>
        </div>

        <div class="bg-white rounded-xl border border-[color:var(--color-hairline)] p-6 space-y-4">
          <h2 class="text-sm font-semibold text-[color:var(--color-ink)]">Heading and intro</h2>
          <div>
            <label for="coupon-h1" class="block text-[11px] font-medium text-[color:var(--color-ink-muted)] mb-1">H1</label>
            <input id="coupon-h1" v-model="form.h1" maxlength="255" :disabled="!ready" :placeholder="defaults.h1" :class="['ui-input', form.errors.h1 ? 'border-red-500' : '']" />
            <p v-if="form.errors.h1" class="mt-1 text-[12px] text-red-600">{{ form.errors.h1 }}</p>
          </div>
          <RichHtmlField
            v-if="ready"
            v-model="form.intro_html"
            label="Intro"
            :error="form.errors.intro_html"
            :rows="5"
            :min-height="120"
            :max-length="5000"
            hint="One or two sentences under the H1, above the code. There is no default intro."
          />
        </div>

        <div class="bg-white rounded-xl border border-[color:var(--color-hairline)] p-6 space-y-4">
          <h2 class="text-sm font-semibold text-[color:var(--color-ink)]">Page copy</h2>
          <RichHtmlField
            v-if="ready"
            v-model="form.body_html"
            label="Copy"
            :error="form.errors.body_html"
            :rows="18"
            :min-height="300"
            hint="Shown below the how-to-use steps. Replaces the default &quot;About {vendor}&quot; paragraph. Use H2 and H3 for sections."
          />
          <p v-else class="text-[12px] text-[color:var(--color-ink-subtle)]">Available after the database update.</p>
        </div>

        <div class="bg-white rounded-xl border border-[color:var(--color-hairline)] p-6 space-y-3">
          <h2 class="text-sm font-semibold text-[color:var(--color-ink)]">FAQs</h2>
          <p class="text-[12px] text-[color:var(--color-ink-muted)]">Shown on the page and used for the FAQ schema, so both always match. Up to 12. When empty, the default question blocks show (they have no FAQ schema).</p>
          <FaqListField v-model="form.faqs" :errors="form.errors" :disabled="!ready" empty-text="No FAQs yet. The default question blocks show." />
        </div>

        <div class="flex items-center justify-end gap-4">
          <span v-if="savedAt" class="text-[12px] text-emerald-700">Saved {{ savedAt }}</span>
          <span v-else-if="hasErrors" class="text-[12px] text-red-600">Not saved. Fix the fields marked in red.</span>
          <a :href="brand.url" target="_blank" class="text-[13px] text-[color:var(--color-ink-muted)] hover:text-[color:var(--color-ink)]">View live page ↗</a>
          <button type="submit" :disabled="form.processing || !ready" class="bg-[color:var(--color-ink)] text-white rounded-lg px-5 py-2 text-sm font-semibold disabled:opacity-40">{{ form.processing ? 'Saving…' : 'Save' }}</button>
        </div>
      </form>
    </div>
  </AdminLayout>
</template>

<script setup>
import { computed, ref } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'
import PageHeader from '@/components/admin/PageHeader.vue'
import RichHtmlField from '@/components/admin/RichHtmlField.vue'
import FaqListField from '@/components/admin/FaqListField.vue'
import AdminLayout from './Layout.vue'

const props = defineProps({
  brand: { type: Object, required: true },
  defaults: { type: Object, required: true },
  content: { type: Object, required: true },
  ready: { type: Boolean, default: false },
  // { ready, days, date, date_label, code, showing, until, hidden_because }
  codeCheck: { type: Object, default: () => ({ ready: false, days: 30 }) },
  // "Prices checked" on the page: { ready, shown, source, ... } (PriceCheck::stateFor).
  priceCheck: { type: Object, default: () => ({ ready: false }) },
})

const form = useForm({
  title: props.content.title || '',
  meta_description: props.content.meta_description || '',
  h1: props.content.h1 || '',
  intro_html: props.content.intro_html || '',
  body_html: props.content.body_html || '',
  faqs: (props.content.faqs || []).map(f => ({ question: f.question || '', answer: f.answer || '' })),
})

const savedAt = ref('')
const hasErrors = computed(() => Object.keys(form.errors).length > 0)

function submit() {
  savedAt.value = ''
  form.faqs = form.faqs.filter(f => (f.question || '').trim() !== '' || (f.answer || '').trim() !== '')
  form.put(`/admin/seo/coupons/${props.brand.id}`, {
    preserveScroll: true,
    onSuccess: () => { savedAt.value = new Date().toLocaleTimeString() },
  })
}

// The browser's own date, so the agency's "today" is never refused.
const todayLocal = (() => {
  const d = new Date()
  d.setMinutes(d.getMinutes() - d.getTimezoneOffset())
  return d.toISOString().slice(0, 10)
})()

const check = useForm({ verified_on: props.codeCheck.date || '' })
const checkSavedAt = ref('')

const checkStatus = computed(() => {
  const c = props.codeCheck
  if (!c.date) {
    return { text: 'Not checked yet. The page shows no date.', tone: 'text-[color:var(--color-ink-subtle)]' }
  }
  if (c.showing) {
    return { text: `The page shows "Code last verified ${c.date_label}" until ${c.until}.`, tone: 'text-emerald-700' }
  }
  if (c.hidden_because === 'code_changed') {
    return { text: `Not shown: ${c.code || 'the code'} was checked on ${c.date_label}, and the code is now ${props.brand.code || 'gone'}.`, tone: 'text-amber-800' }
  }
  return { text: `Not shown: the last check, on ${c.date_label}, is more than ${c.days} days old.`, tone: 'text-amber-800' }
})

// preserveState keeps unsaved copy in the form below.
function saveCheck(day) {
  checkSavedAt.value = ''
  check.transform(() => ({ verified_on: day || null })).put(`/admin/seo/coupons/${props.brand.id}/code-check`, {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => {
      check.verified_on = props.codeCheck.date || ''
      checkSavedAt.value = new Date().toLocaleTimeString()
    },
  })
}
</script>
