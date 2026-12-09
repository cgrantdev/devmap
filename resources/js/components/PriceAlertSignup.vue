<template>
  <section
    class="rounded-[14px] border border-[color:var(--color-hairline)] bg-white p-4 sm:p-5"
    :aria-labelledby="headingId"
  >
    <div class="flex flex-col md:flex-row md:items-center gap-4 md:gap-6">
      <div class="flex items-start gap-3 md:flex-1 min-w-0">
        <span class="flex-shrink-0 inline-flex items-center justify-center w-9 h-9 rounded-[10px] bg-[color:var(--color-accent-50)] text-[color:var(--color-accent-700)]" aria-hidden="true">
          <svg class="w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
        </span>
        <div class="min-w-0">
          <h2 :id="headingId" class="text-[15px] font-semibold leading-snug text-[color:var(--color-ink)]">{{ heading }}</h2>
          <p class="mt-0.5 text-[13px] leading-relaxed text-[color:var(--color-ink-muted)]">{{ detail }}</p>
        </div>
      </div>

      <div class="md:w-[380px] md:flex-shrink-0">
        <div v-if="status === 'confirm' || status === 'subscribed'" class="flex items-start gap-2 text-[13.5px] leading-snug text-[color:var(--color-ink)]" role="status">
          <svg class="w-4 h-4 mt-0.5 flex-shrink-0 text-[color:var(--color-accent-700)]" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
          <span>{{ message }}</span>
        </div>
        <form v-else @submit.prevent="onSubmit">
          <div class="flex gap-2">
            <label :for="inputId" class="sr-only">Email address</label>
            <input
              :id="inputId"
              v-model="email"
              type="email"
              required
              autocomplete="email"
              inputmode="email"
              placeholder="you@example.com"
              class="min-w-0 flex-1 h-11 px-3.5 rounded-[10px] border border-[color:var(--color-hairline)] bg-white text-[15px] text-[color:var(--color-ink)] placeholder:text-[color:var(--color-ink-subtle)] focus:outline-none focus:border-[color:var(--color-accent-500)] focus:ring-2 focus:ring-[color:var(--color-accent-100)]"
            />
            <div class="absolute -left-[9999px] w-px h-px overflow-hidden" aria-hidden="true">
              <label>Website <input v-model="website" type="text" name="website" tabindex="-1" autocomplete="off" /></label>
            </div>
            <button
              type="submit"
              :disabled="loading"
              class="ui-focus flex-shrink-0 h-11 px-4 rounded-[10px] text-[14px] font-semibold text-white bg-gradient-to-b from-[#0284C7] to-[#0369A1] hover:from-[#0369A1] hover:to-[#075985] disabled:opacity-60 transition-colors"
            >
              {{ loading ? 'Sending…' : 'Email me' }}
            </button>
          </div>
          <label class="mt-2 flex items-center gap-2 text-[12.5px] text-[color:var(--color-ink-muted)] cursor-pointer select-none">
            <input v-model="weekly" type="checkbox" class="w-4 h-4 accent-[#0284C7]" />
            Also send me the weekly deals email
          </label>
          <p v-if="status === 'error'" class="mt-1.5 text-[12.5px] text-red-600" role="alert">{{ message }}</p>
        </form>
      </div>
    </div>
  </section>
</template>

<script setup>
import { ref, computed } from 'vue'
import { useEmailSignup } from '@/composables/useEmailSignup'

// "Email me when prices drop" on a compare page (kind compound) or a
// coupon page (kind vendor). No account needed; the address confirms by
// email first. alerts:send-email-alerts checks once a day.
const props = defineProps({
  kind: { type: String, required: true, validator: (v) => ['compound', 'vendor'].includes(v) },
  slug: { type: String, required: true },
  name: { type: String, required: true },
  source: { type: String, required: true },
})

const { email, website, loading, status, message, submit } = useEmailSignup(props.source)
// Unticked by default: the weekly email needs its own yes.
const weekly = ref(false)

const headingId = `price-alert-${props.kind}-${props.slug}`
const inputId = `${headingId}-email`

const heading = computed(() => props.kind === 'compound'
  ? `Get an email when ${props.name} prices drop`
  : `Get an email when ${props.name} has a sale or cuts prices`)

const detail = computed(() => props.kind === 'compound'
  ? `We check every vendor's ${props.name} listings daily and email you when the lowest price per mg falls 5% or more.`
  : `We email you when ${props.name} starts a sale or boosts its code, or a listing drops 10% or more.`)

function onSubmit() {
  submit({ alert: { kind: props.kind, slug: props.slug }, weekly: weekly.value })
}
</script>
