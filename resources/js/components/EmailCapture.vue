<template>
  <transition
    enter-active-class="transition-all duration-300 ease-out"
    enter-from-class="opacity-0 translate-y-4"
    enter-to-class="opacity-100 translate-y-0"
    leave-active-class="transition-all duration-200 ease-in"
    leave-from-class="opacity-100 translate-y-0"
    leave-to-class="opacity-0 translate-y-4"
  >
    <div
      v-if="open"
      role="dialog"
      aria-modal="false"
      aria-labelledby="email-capture-title"
      :class="[
        'fixed z-[55] left-3 right-3 sm:left-auto sm:right-4 sm:w-[360px]',
        raised ? 'bottom-[88px] lg:bottom-4' : 'bottom-3 sm:bottom-4',
      ]"
    >
      <div class="relative rounded-[14px] border border-[color:var(--color-hairline)] bg-white shadow-[0_24px_56px_-16px_rgba(11,16,32,0.35)] p-4 sm:p-5">
        <button
          type="button"
          aria-label="Close"
          class="ui-focus absolute top-1.5 right-1.5 inline-flex items-center justify-center w-9 h-9 rounded-[8px] text-[color:var(--color-ink-subtle)] hover:text-[color:var(--color-ink)] hover:bg-[color:var(--color-hairline-soft)] transition-colors"
          @click="dismiss"
        >
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
        </button>

        <template v-if="status === 'confirm' || status === 'subscribed'">
          <div class="flex items-start gap-3 pr-8" role="status">
            <span class="flex-shrink-0 mt-0.5 inline-flex items-center justify-center w-8 h-8 rounded-full bg-[color:var(--color-accent-50)] text-[color:var(--color-accent-700)]">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
            </span>
            <div>
              <div class="text-[15px] font-semibold text-[color:var(--color-ink)]">{{ status === 'confirm' ? 'Check your inbox' : "You're on the list" }}</div>
              <p class="mt-0.5 text-[13px] leading-snug text-[color:var(--color-ink-muted)]">{{ message }}</p>
            </div>
          </div>
        </template>

        <template v-else>
          <div class="pr-8">
            <div class="text-[11px] uppercase tracking-[0.12em] font-semibold text-[color:var(--color-accent-700)]">Weekly deals email</div>
            <h2 id="email-capture-title" class="mt-1 text-[16px] sm:text-[17px] font-semibold leading-snug text-[color:var(--color-ink)]">
              Get the week's biggest peptide price drops
            </h2>
            <p class="hidden sm:block mt-1 text-[13px] leading-snug text-[color:var(--color-ink-muted)]">
              Plus sales and new vendor codes. One email a week; unsubscribe anytime.
            </p>
          </div>
          <form class="mt-3 flex gap-2" @submit.prevent="onSubmit">
            <label for="email-capture-input" class="sr-only">Email address</label>
            <input
              id="email-capture-input"
              ref="inputRef"
              v-model="email"
              type="email"
              required
              autocomplete="email"
              inputmode="email"
              placeholder="you@example.com"
              class="min-w-0 flex-1 h-11 px-3.5 rounded-[10px] border border-[color:var(--color-hairline)] bg-white text-[15px] text-[color:var(--color-ink)] placeholder:text-[color:var(--color-ink-subtle)] focus:outline-none focus:border-[color:var(--color-accent-500)] focus:ring-2 focus:ring-[color:var(--color-accent-100)]"
            />
            <!-- Honeypot: hidden from people, filled in by bots. -->
            <div class="absolute -left-[9999px] w-px h-px overflow-hidden" aria-hidden="true">
              <label>Website <input v-model="website" type="text" name="website" tabindex="-1" autocomplete="off" /></label>
            </div>
            <button
              type="submit"
              :disabled="loading"
              class="ui-focus flex-shrink-0 h-11 px-4 rounded-[10px] text-[14px] font-semibold text-white bg-gradient-to-b from-[#0284C7] to-[#0369A1] hover:from-[#0369A1] hover:to-[#075985] disabled:opacity-60 transition-colors"
            >
              {{ loading ? 'Sending…' : 'Sign me up' }}
            </button>
          </form>
          <p v-if="status === 'error'" class="mt-2 text-[12.5px] text-red-600" role="alert">{{ message }}</p>
          <p class="mt-2 text-[11px] leading-snug text-[color:var(--color-ink-subtle)]">
            We'll email you a link to confirm. See our <a href="/privacy" class="underline hover:text-[color:var(--color-ink-muted)]">privacy policy</a>.
          </p>
        </template>
      </div>
    </div>
  </transition>
</template>

<script setup>
import { ref, onMounted, onUnmounted, nextTick } from 'vue'
import { useEmailSignup, emailCaptureEligible, markEmailCaptureDismissed } from '@/composables/useEmailSignup'

// Small slide-in that asks for an email once per visitor (Colin, Dec 8
// 2026). It shows after 30 seconds on a page, or once the visitor is
// halfway down it (but not in the first 8 seconds). A dismissal hides it
// for 14 days; a signup anywhere hides it for good. The layout decides
// which pages and visitors get it.
defineProps({
  // Sit above the phone sticky bar on pages that have one.
  raised: { type: Boolean, default: false },
})

const SHOW_AFTER_MS = 30000
const SCROLL_ARM_MS = 8000

const open = ref(false)
const inputRef = ref(null)
const { email, website, loading, status, message, submit, track } = useEmailSignup('slide_in')

let showTimer = null
let armTimer = null
let closeTimer = null
let armed = false

function show() {
  if (open.value || !emailCaptureEligible()) return
  open.value = true
  stopWatching()
  track('email_capture_shown', { page_path: window.location.pathname })
}

function onScroll() {
  if (!armed) return
  const doc = document.documentElement
  const room = doc.scrollHeight - window.innerHeight
  if (room > 0 && window.scrollY / room >= 0.5) show()
}

function onKey(e) {
  if (e.key === 'Escape' && open.value) dismiss()
}

function stopWatching() {
  clearTimeout(showTimer)
  clearTimeout(armTimer)
  window.removeEventListener('scroll', onScroll)
}

function dismiss() {
  open.value = false
  if (status.value !== 'confirm' && status.value !== 'subscribed') markEmailCaptureDismissed()
}

async function onSubmit() {
  const result = await submit()
  if (result === 'confirm' || result === 'subscribed') {
    closeTimer = setTimeout(() => { open.value = false }, 8000)
  } else {
    await nextTick()
    inputRef.value?.focus()
  }
}

onMounted(() => {
  if (!emailCaptureEligible()) return
  showTimer = setTimeout(show, SHOW_AFTER_MS)
  armTimer = setTimeout(() => { armed = true; onScroll() }, SCROLL_ARM_MS)
  window.addEventListener('scroll', onScroll, { passive: true })
  window.addEventListener('keydown', onKey)
})

onUnmounted(() => {
  stopWatching()
  clearTimeout(closeTimer)
  window.removeEventListener('keydown', onKey)
})
</script>
