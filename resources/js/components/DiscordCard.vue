<template>
  <transition
    enter-active-class="transition-all duration-300 ease-out motion-reduce:transition-none"
    enter-from-class="opacity-0 translate-y-4"
    enter-to-class="opacity-100 translate-y-0"
    leave-active-class="transition-all duration-200 ease-in motion-reduce:transition-none"
    leave-from-class="opacity-100 translate-y-0"
    leave-to-class="opacity-0 translate-y-4"
  >
    <div
      v-if="open"
      role="dialog"
      aria-modal="false"
      aria-labelledby="discord-card-title"
      aria-describedby="discord-card-text"
      :class="[
        'fixed z-[55] left-3 right-3 sm:left-auto sm:right-4 sm:w-[360px]',
        raised ? 'bottom-[88px] lg:bottom-4' : 'bottom-3 sm:bottom-4',
      ]"
    >
      <div class="relative overflow-hidden rounded-[16px] border border-[color:var(--color-hairline)] bg-white shadow-[0_24px_56px_-16px_rgba(11,16,32,0.4)]">
        <!-- Discord band: two chat bubbles, the second one typing. -->
        <div class="relative h-[60px] sm:h-[84px] overflow-hidden bg-gradient-to-br from-[#5865F2] to-[#4752C4]" aria-hidden="true">
          <div class="absolute -right-10 -top-16 w-44 h-44 rounded-full bg-white/[0.07]"></div>
          <svg class="absolute right-14 top-2 sm:top-4 w-[118px] sm:w-[150px] h-auto text-white" viewBox="0 0 150 64" fill="none">
            <rect x="0" y="2" width="86" height="28" rx="14" fill="currentColor" fill-opacity="0.18" />
            <path d="M16 29 L12 40 L28 29 Z" fill="currentColor" fill-opacity="0.18" />
            <rect x="60" y="30" width="72" height="26" rx="13" fill="currentColor" fill-opacity="0.3" />
            <path d="M118 55 L126 63 L124 52 Z" fill="currentColor" fill-opacity="0.3" />
            <circle cx="82" cy="43" r="3.2" fill="currentColor" fill-opacity="0.95" />
            <circle cx="96" cy="43" r="3.2" fill="currentColor" fill-opacity="0.7" />
            <circle cx="110" cy="43" r="3.2" fill="currentColor" fill-opacity="0.45" />
          </svg>
        </div>
        <div class="absolute left-4 sm:left-5 top-[30px] sm:top-[52px] w-12 h-12 sm:w-14 sm:h-14 rounded-[13px] bg-white shadow-[0_10px_24px_-8px_rgba(71,82,196,0.6)] ring-1 ring-black/[0.04] flex items-center justify-center" aria-hidden="true">
          <svg class="w-7 h-7 sm:w-8 sm:h-8 text-[#5865F2]" fill="currentColor" viewBox="0 0 24 24"><path :d="DISCORD_LOGO" /></svg>
        </div>
        <button
          type="button"
          aria-label="Close"
          class="ui-focus absolute top-1.5 right-1.5 inline-flex items-center justify-center w-9 h-9 rounded-[8px] text-white/80 hover:text-white hover:bg-white/15 transition-colors"
          @click="dismiss"
        >
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg>
        </button>

        <div class="px-4 sm:px-5 pt-8 sm:pt-10 pb-4 sm:pb-5">
          <h2 id="discord-card-title" class="text-[16px] sm:text-[17px] font-semibold leading-snug text-[color:var(--color-ink)]">
            Join the Peptidemap Discord
          </h2>
          <p id="discord-card-text" class="mt-1 text-[13px] sm:text-[13.5px] leading-snug text-[color:var(--color-ink-muted)]">
            Ask questions and compare notes on vendors, prices and codes.
          </p>
          <ul class="hidden sm:grid mt-3 gap-1.5">
            <li v-for="point in POINTS" :key="point" class="flex items-start gap-2 text-[13px] leading-snug text-[color:var(--color-ink)]">
              <svg class="mt-[2px] w-3.5 h-3.5 flex-shrink-0 text-[#5865F2]" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12" /></svg>
              {{ point }}
            </li>
          </ul>
          <a
            :href="DISCORD_INVITE_URL"
            target="_blank"
            rel="noopener"
            class="ui-focus mt-3.5 sm:mt-4 flex items-center justify-center gap-2 h-11 rounded-[10px] bg-[#5865F2] hover:bg-[#4752C4] text-white text-[14px] font-semibold shadow-[0_6px_16px_-6px_rgba(88,101,242,0.7)] transition-colors"
            @click="join"
          >
            <svg class="w-[18px] h-[18px]" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path :d="DISCORD_LOGO" /></svg>
            Join the Discord
          </a>
          <button
            type="button"
            class="ui-focus hidden sm:block mt-1.5 w-full h-9 rounded-[8px] text-[12.5px] font-medium text-[color:var(--color-ink-subtle)] hover:text-[color:var(--color-ink-muted)] transition-colors"
            @click="dismiss"
          >
            Not now
          </button>
        </div>
      </div>
    </div>
  </transition>
</template>

<script setup>
import { ref, onMounted, onUnmounted } from 'vue'
import { DISCORD_INVITE_URL, discordCardEligible, markDiscordDismissed, markDiscordJoined, trackDiscord } from '@/composables/useDiscordInvite'

// The corner popup since Dec 16 2026 (Colin: a "JOIN THE DISCORD popup"
// instead of the email card). Same slot and timing as the email card: 30
// seconds on a page, or halfway down it (not in the first 8 seconds).
// The layout decides which pages get it; useDiscordInvite decides which
// visitors (never after joining, not for 30 days after a close).
defineProps({
  // Sit above the phone sticky bar on pages that have one.
  raised: { type: Boolean, default: false },
})
const emit = defineEmits(['joined'])

const DISCORD_LOGO = 'M20.317 4.37a19.791 19.791 0 00-4.885-1.515.074.074 0 00-.079.037c-.21.375-.444.864-.608 1.25a18.27 18.27 0 00-5.487 0 12.64 12.64 0 00-.617-1.25.077.077 0 00-.079-.037A19.736 19.736 0 003.677 4.37a.07.07 0 00-.032.027C.533 9.046-.32 13.58.099 18.057a.082.082 0 00.031.057 19.9 19.9 0 005.993 3.03.078.078 0 00.084-.028c.462-.63.874-1.295 1.226-1.994a.076.076 0 00-.041-.106 13.107 13.107 0 01-1.872-.892.077.077 0 01-.008-.128 10.2 10.2 0 00.372-.292.074.074 0 01.077-.01c3.928 1.793 8.18 1.793 12.062 0a.074.074 0 01.078.01c.12.098.246.198.373.292a.077.077 0 01-.006.127 12.299 12.299 0 01-1.873.892.077.077 0 00-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 00.084.028 19.839 19.839 0 006.002-3.03.077.077 0 00.032-.054c.5-5.177-.838-9.674-3.549-13.66a.061.061 0 00-.031-.03z'
const POINTS = [
  'Ask about a vendor before you order',
  'Share the codes and price drops you find',
  'Free, and you can leave any time',
]
const SHOW_AFTER_MS = 30000
const SCROLL_ARM_MS = 8000

const open = ref(false)
let showTimer = null
let armTimer = null
let armed = false

function show() {
  if (open.value || !discordCardEligible()) return
  open.value = true
  stopWatching()
  trackDiscord('discord_card_shown')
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
  markDiscordDismissed()
}

function join() {
  open.value = false
  markDiscordJoined('card')
  emit('joined')
}

onMounted(() => {
  if (!discordCardEligible()) return
  showTimer = setTimeout(show, SHOW_AFTER_MS)
  armTimer = setTimeout(() => { armed = true; onScroll() }, SCROLL_ARM_MS)
  window.addEventListener('scroll', onScroll, { passive: true })
  window.addEventListener('keydown', onKey)
})

onUnmounted(() => {
  stopWatching()
  window.removeEventListener('keydown', onKey)
})
</script>
