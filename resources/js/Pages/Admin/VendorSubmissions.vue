<template>
  <AdminLayout>
    <PageHeader title="Vendor submissions" subtitle="Sales, COAs and locations vendors send from their dashboard. Nothing shows on a coupon page until you approve it.">
      <template #actions>
        <div class="flex gap-1">
          <Link
            v-for="t in TABS"
            :key="t.value"
            :href="`/admin/vendor-submissions?status=${t.value}`"
            :class="['px-3 py-1.5 text-[12px] rounded font-medium', status === t.value ? 'bg-[color:var(--color-ink)] text-white' : 'bg-white border border-[color:var(--color-hairline)] text-[color:var(--color-ink-muted)] hover:text-[color:var(--color-ink)]']"
          >{{ t.label }}</Link>
        </div>
      </template>
    </PageHeader>

    <div class="max-w-5xl mx-auto px-6 py-6 space-y-8">
      <p v-if="!ready" class="px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-[13px] text-amber-900">
        Vendor submissions turn on after the pending database update.
      </p>
      <p v-else-if="!sales.length && !coas.length && !locations.length" class="px-4 py-10 text-center text-[13px] text-[color:var(--color-ink-muted)] bg-white rounded-xl border border-[color:var(--color-hairline)]">
        {{ status === 'pending' ? 'Nothing is waiting for review.' : `No ${status} submissions yet.` }}
      </p>

      <!-- Sales -->
      <section v-if="sales.length">
        <h2 class="text-sm font-semibold text-[color:var(--color-ink)] mb-1">Sales <span class="text-[color:var(--color-ink-subtle)] font-normal">({{ sales.length }})</span></h2>
        <p class="text-[12px] text-[color:var(--color-ink-muted)] mb-3">An approved sale shows as the banner "Current {vendor} sale: {sale line} until {end date}" from its start to its end.</p>
        <div class="space-y-3">
          <div v-for="s in sales" :key="`sale-${s.id}`" class="bg-white rounded-xl border border-[color:var(--color-hairline)] p-5">
            <div class="flex items-baseline justify-between gap-3 flex-wrap">
              <a :href="`/admin/vendors/${s.brand.id}/edit`" class="text-[13px] font-semibold text-[color:var(--color-ink)] hover:underline">{{ s.brand.name }}</a>
              <span class="text-[11px] text-[color:var(--color-ink-subtle)]">Sent {{ s.submitted_label }}<template v-if="s.submitted_by"> by {{ s.submitted_by }}</template></span>
            </div>
            <div class="mt-2 text-[15px] font-semibold text-[color:var(--color-ink)]">{{ s.title }}</div>
            <p v-if="s.description" class="mt-1 text-[13px] text-[color:var(--color-ink-muted)] whitespace-pre-line">{{ s.description }}</p>
            <dl class="mt-2 grid grid-cols-2 sm:grid-cols-4 gap-x-4 gap-y-1 text-[12px]">
              <div><dt class="text-[color:var(--color-ink-subtle)]">Discount</dt><dd class="font-medium text-[color:var(--color-ink)]">{{ s.percent != null ? `${s.percent}%` : '—' }}</dd></div>
              <div><dt class="text-[color:var(--color-ink-subtle)]">Code</dt><dd class="font-medium text-[color:var(--color-ink)] ui-mono">{{ s.code || 'None' }}</dd></div>
              <div><dt class="text-[color:var(--color-ink-subtle)]">Starts</dt><dd class="font-medium text-[color:var(--color-ink)]">{{ s.starts_label || 'When approved' }}</dd></div>
              <div><dt class="text-[color:var(--color-ink-subtle)]">Ends</dt><dd :class="['font-medium', s.ended ? 'text-red-700' : 'text-[color:var(--color-ink)]']">{{ s.ends_label || '—' }}<template v-if="s.ended"> (passed)</template></dd></div>
            </dl>
            <p class="mt-2 text-[12px] text-[color:var(--color-ink-muted)]">{{ s.stacks_with_affiliate ? 'The vendor says it works together with the Peptidemap code.' : 'Not stated to work with the Peptidemap code.' }}</p>
            <ReviewControls :item="s" kind="sale" :status="status" />
          </div>
        </div>
      </section>

      <!-- COAs -->
      <section v-if="coas.length">
        <h2 class="text-sm font-semibold text-[color:var(--color-ink)] mb-1">COAs <span class="text-[color:var(--color-ink-subtle)] font-normal">({{ coas.length }})</span></h2>
        <p class="text-[12px] text-[color:var(--color-ink-muted)] mb-3">Open each file before approving. The page marks COAs as supplied by the vendor.</p>
        <div class="space-y-3">
          <div v-for="c in coas" :key="`coa-${c.id}`" class="bg-white rounded-xl border border-[color:var(--color-hairline)] p-5 flex gap-4">
            <a :href="c.file_url || c.image_url" target="_blank" rel="noopener" class="flex-shrink-0 w-28 border border-[color:var(--color-hairline)] bg-[color:var(--color-bg)] overflow-hidden">
              <img v-if="c.image_url" :src="c.image_url" :alt="`${c.compound} COA`" class="w-full aspect-[3/4] object-cover object-top" />
              <div v-else class="w-full aspect-[3/4] flex items-center justify-center text-[11px] font-semibold uppercase tracking-wider text-[color:var(--color-ink-subtle)]">Open PDF</div>
            </a>
            <div class="min-w-0 flex-1">
              <div class="flex items-baseline justify-between gap-3 flex-wrap">
                <a :href="`/admin/vendors/${c.brand.id}/edit`" class="text-[13px] font-semibold text-[color:var(--color-ink)] hover:underline">{{ c.brand.name }}</a>
                <span class="text-[11px] text-[color:var(--color-ink-subtle)]">Sent {{ c.submitted_label }}<template v-if="c.submitted_by"> by {{ c.submitted_by }}</template></span>
              </div>
              <div class="mt-1 text-[14px] font-semibold text-[color:var(--color-ink)]">{{ c.compound }}<span v-if="c.is_pdf" class="font-normal text-[color:var(--color-ink-subtle)]"> · PDF{{ c.image_url ? ' with a first-page picture' : '' }}</span></div>
              <div class="text-[12px] text-[color:var(--color-ink-muted)]">{{ [c.lab, c.purity, c.batch ? `Batch ${c.batch}` : null, c.tested_on_label].filter(Boolean).join(' · ') || 'No lab, purity or date given' }}</div>
              <div v-if="c.product_label" class="text-[12px] text-[color:var(--color-ink-muted)]">For the listing <strong class="font-semibold text-[color:var(--color-ink)]">{{ c.product_label }}</strong>: once approved, it shows next to that price on the vendor page.</div>
              <a :href="c.file_url || c.image_url" target="_blank" rel="noopener" class="inline-block mt-1 text-[12px] font-semibold text-[color:var(--color-accent-700)] hover:underline">Open the file ↗</a>
              <ReviewControls :item="c" kind="coa" :status="status" />
            </div>
          </div>
        </div>
      </section>

      <!-- Locations -->
      <section v-if="locations.length">
        <h2 class="text-sm font-semibold text-[color:var(--color-ink)] mb-1">Location and business details <span class="text-[color:var(--color-ink-subtle)] font-normal">({{ locations.length }})</span></h2>
        <p class="text-[12px] text-[color:var(--color-ink-muted)] mb-3">City and region show on the coupon page next to where the vendor ships. The legal company name and returns line show on the vendor page. Approving replaces the current values.</p>
        <div class="space-y-3">
          <div v-for="l in locations" :key="`location-${l.id}`" class="bg-white rounded-xl border border-[color:var(--color-hairline)] p-5">
            <div class="flex items-baseline justify-between gap-3 flex-wrap">
              <a :href="`/admin/vendors/${l.brand.id}/edit`" class="text-[13px] font-semibold text-[color:var(--color-ink)] hover:underline">{{ l.brand.name }}</a>
              <span class="text-[11px] text-[color:var(--color-ink-subtle)]">Sent {{ l.submitted_label }}<template v-if="l.submitted_by"> by {{ l.submitted_by }}</template></span>
            </div>
            <dl v-if="l.has_location !== false" class="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-2 text-[13px]">
              <div>
                <dt class="text-[11px] text-[color:var(--color-ink-subtle)]">City and region asked for</dt>
                <dd class="font-semibold text-[color:var(--color-ink)]">{{ placeLine(l.city, l.region) }}</dd>
              </div>
              <div>
                <dt class="text-[11px] text-[color:var(--color-ink-subtle)]">Now</dt>
                <dd class="text-[color:var(--color-ink-muted)]">{{ placeLine(l.current_city, l.current_region) }}<template v-if="l.country"> · {{ l.country }}</template></dd>
              </div>
            </dl>
            <dl v-for="d in (l.details || [])" :key="`detail-${l.id}-${d.field}`" class="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-2 text-[13px]">
              <div>
                <dt class="text-[11px] text-[color:var(--color-ink-subtle)]">{{ d.label }} asked for</dt>
                <dd class="font-semibold text-[color:var(--color-ink)] break-words">{{ d.value || 'remove it' }}</dd>
              </div>
              <div>
                <dt class="text-[11px] text-[color:var(--color-ink-subtle)]">Now</dt>
                <dd class="text-[color:var(--color-ink-muted)] break-words">{{ d.current || 'not set' }}</dd>
              </div>
            </dl>
            <ReviewControls :item="l" kind="location" :status="status" />
          </div>
        </div>
      </section>
    </div>
  </AdminLayout>
</template>

<script setup>
import { defineComponent, h, reactive } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import PageHeader from '@/components/admin/PageHeader.vue'
import AdminLayout from './Layout.vue'

defineProps({
  ready: { type: Boolean, default: false },
  status: { type: String, default: 'pending' },
  sales: { type: Array, default: () => [] },
  coas: { type: Array, default: () => [] },
  locations: { type: Array, default: () => [] },
})

const TABS = [
  { value: 'pending', label: 'Waiting' },
  { value: 'approved', label: 'Approved' },
  { value: 'rejected', label: 'Rejected' },
]

function placeLine(city, region) {
  const parts = [city, region].filter(Boolean)
  return parts.length ? parts.join(', ') : 'None'
}

// One note per item; a rejection needs one, the vendor sees it.
const notes = reactive({})
const errors = reactive({})
const busy = reactive({})

function decide(kind, item, action) {
  const key = `${kind}-${item.id}`
  errors[key] = ''
  busy[key] = true
  router.post(`/admin/vendor-submissions/${kind}/${item.id}/${action}`, { note: notes[key] || '' }, {
    preserveScroll: true,
    onError: (e) => { errors[key] = e.note || 'Could not save. Try again.' },
    onSuccess: () => { notes[key] = '' },
    onFinish: () => { busy[key] = false },
  })
}

// Approve / reject row, or the decision once made.
const ReviewControls = defineComponent({
  props: { item: Object, kind: String, status: String },
  setup(props) {
    return () => {
      const key = `${props.kind}-${props.item.id}`
      if (props.status !== 'pending') {
        return h('p', { class: 'mt-3 text-[12px] text-[color:var(--color-ink-muted)]' }, [
          `${props.status === 'approved' ? 'Approved' : 'Rejected'} ${props.item.reviewed_label || ''}`,
          props.item.reviewed_by ? ` by ${props.item.reviewed_by}` : '',
          props.item.review_note ? `. Note: "${props.item.review_note}"` : '',
        ].join(''))
      }
      return h('div', { class: 'mt-3 pt-3 border-t border-[color:var(--color-hairline)] flex flex-wrap items-start gap-2' }, [
        h('div', { class: 'flex-1 min-w-[220px]' }, [
          h('input', {
            type: 'text',
            maxlength: 500,
            value: notes[key] || '',
            onInput: (e) => { notes[key] = e.target.value },
            placeholder: 'Note for the vendor (needed to reject)',
            class: 'ui-input w-full text-[13px]',
          }),
          errors[key] ? h('p', { class: 'mt-1 text-[12px] text-red-600' }, errors[key]) : null,
        ]),
        h('button', {
          type: 'button',
          disabled: busy[key],
          onClick: () => decide(props.kind, props.item, 'approve'),
          class: 'h-[38px] px-4 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[13px] font-semibold disabled:opacity-40',
        }, 'Approve'),
        h('button', {
          type: 'button',
          disabled: busy[key],
          onClick: () => decide(props.kind, props.item, 'reject'),
          class: 'h-[38px] px-4 rounded-lg border border-red-300 text-red-700 hover:bg-red-50 text-[13px] font-semibold disabled:opacity-40',
        }, 'Reject'),
      ])
    }
  },
})
</script>
