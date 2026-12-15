<template>
  <!-- The teaser: a corner tab that opens the popup. It comes a few
       seconds after a page loads and again after the popup is closed;
       its own × hides it. -->
  <Transition
    enter-active-class="transition duration-300 ease-out motion-reduce:transition-none"
    enter-from-class="opacity-0 translate-y-3"
    leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
    leave-to-class="opacity-0 translate-y-3"
  >
    <div
      v-if="teaserVisible"
      :class="[
        'fixed z-[55] right-3 sm:right-5',
        raised ? 'bottom-[88px] lg:bottom-5' : 'bottom-3 sm:bottom-5',
      ]"
    >
      <button
        type="button"
        aria-haspopup="dialog"
        class="ui-focus flex items-center gap-2.5 h-12 sm:h-14 pl-1.5 sm:pl-2 pr-4 sm:pr-5 rounded-full bg-[#5865F2] hover:bg-[#4752C4] text-white shadow-[0_14px_32px_-12px_rgba(71,82,196,0.85)] transition-colors"
        @click="openFromTeaser"
      >
        <span class="flex-shrink-0 w-9 h-9 sm:w-10 sm:h-10 rounded-full bg-white flex items-center justify-center" aria-hidden="true">
          <svg class="w-5 h-5 sm:w-[22px] sm:h-[22px] text-[#5865F2]" fill="currentColor" viewBox="0 0 24 24"><path :d="DISCORD_LOGO" /></svg>
        </span>
        <span class="text-left leading-tight">
          <span class="block text-[13.5px] sm:text-[14.5px] font-semibold">Join our Discord</span>
          <span class="hidden sm:block mt-0.5 text-[12px] font-medium text-white/75">Ask before you order</span>
        </span>
      </button>
      <button
        type="button"
        aria-label="Hide the Discord invite"
        class="ui-focus absolute -top-2 -left-2 w-6 h-6 rounded-full bg-white text-[color:var(--color-ink-muted)] hover:text-[color:var(--color-ink)] ring-1 ring-black/10 shadow-[0_2px_6px_rgba(11,16,32,0.18)] flex items-center justify-center before:absolute before:-inset-2.5 before:content-['']"
        @click="hideTeaser"
      >
        <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg>
      </button>
    </div>
  </Transition>

  <Teleport to="body">
    <div v-if="mounted" class="fixed inset-0 z-[80]">
      <Transition
        appear
        enter-active-class="transition-opacity duration-300 ease-out motion-reduce:transition-none"
        enter-from-class="opacity-0"
        leave-active-class="transition-opacity duration-200 ease-in motion-reduce:transition-none"
        leave-to-class="opacity-0"
      >
        <div v-if="open" class="absolute inset-0 bg-[rgba(11,16,32,0.6)] backdrop-blur-[3px]" aria-hidden="true" @click="dismiss('backdrop')"></div>
      </Transition>

      <!-- Phones: a sheet from the bottom, in thumb reach. Wider screens: the middle. -->
      <div class="absolute inset-0 flex items-end justify-center sm:items-center sm:p-6 pointer-events-none">
        <Transition
          appear
          enter-active-class="transition duration-300 ease-out motion-reduce:transition-none"
          enter-from-class="opacity-0 translate-y-full sm:translate-y-4 sm:scale-[0.97]"
          leave-active-class="transition duration-200 ease-in motion-reduce:transition-none"
          leave-to-class="opacity-0 translate-y-full sm:translate-y-4 sm:scale-[0.97]"
          @after-leave="onClosed"
        >
          <div
            v-if="open"
            ref="panel"
            role="dialog"
            aria-modal="true"
            aria-labelledby="discord-popup-title"
            aria-describedby="discord-popup-text"
            tabindex="-1"
            class="pointer-events-auto relative w-full sm:w-[440px] max-h-[94vh] overflow-y-auto overscroll-contain rounded-t-[22px] sm:rounded-[22px] bg-white shadow-[0_32px_80px_-24px_rgba(11,16,32,0.6)] focus:outline-none"
            @keydown="onPanelKeydown"
          >
            <button
              type="button"
              aria-label="Close"
              class="ui-focus absolute z-10 top-3 right-3 inline-flex items-center justify-center w-10 h-10 rounded-full bg-black/15 text-white hover:bg-black/25 transition-colors"
              @click="dismiss('close')"
            >
              <svg class="w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg>
            </button>

            <!-- The teaser: a peek at #general. The first message is ours;
                 the rest are blurred shapes, not text. -->
            <div class="relative overflow-hidden bg-gradient-to-br from-[#5865F2] via-[#5865F2] to-[#4752C4] px-4 pt-[52px] pb-4 sm:px-6 sm:pt-16 sm:pb-6" aria-hidden="true">
              <div class="absolute -right-20 -top-24 w-64 h-64 rounded-full bg-white/[0.08]"></div>
              <div class="absolute -left-12 -bottom-20 w-44 h-44 rounded-full bg-white/[0.06]"></div>
              <div class="absolute left-4 sm:left-6 top-[15px] sm:top-5 flex items-center gap-2">
                <svg class="w-[22px] h-[22px] text-white" fill="currentColor" viewBox="0 0 24 24"><path :d="DISCORD_LOGO" /></svg>
                <span class="text-[12px] font-semibold uppercase tracking-[0.08em] text-white/90">A peek inside</span>
              </div>

              <div class="relative rounded-[14px] bg-[#313338] ring-1 ring-black/20 shadow-[0_20px_44px_-14px_rgba(0,0,0,0.55)] overflow-hidden">
                <div class="flex items-center gap-1.5 h-10 px-3.5 border-b border-black/30 text-[13.5px] font-semibold text-white/90">
                  <svg class="w-4 h-4 text-white/40" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" stroke-linecap="round"><path d="M5 9h14M4 15h14M10 3 8 21M16 3l-2 18" /></svg>
                  general
                </div>
                <div class="relative px-3.5 pt-3 pb-12 space-y-3.5 sm:pt-3.5 sm:pb-14 sm:space-y-4">
                  <div class="flex gap-3">
                    <span class="flex-shrink-0 w-9 h-9 rounded-full bg-white flex items-center justify-center overflow-hidden">
                      <img :src="'/favicon-180.png'" alt="" width="22" height="22" class="w-[22px] h-[22px]" />
                    </span>
                    <div class="min-w-0">
                      <div class="flex items-center gap-1.5 leading-none">
                        <span class="text-[13.5px] font-semibold text-white">Peptidemap</span>
                        <span class="rounded-[4px] bg-[#5865F2] px-1 py-[3px] text-[9px] font-bold tracking-wide text-white leading-none">TEAM</span>
                        <span class="text-[11px] text-white/40">Today</span>
                      </div>
                      <p class="mt-1.5 text-[13px] leading-snug text-[#DBDEE1]">Welcome in! Ask about any vendor before you order, and share the codes and price drops you find.</p>
                    </div>
                  </div>
                  <div
                    v-for="(m, i) in BLURRED"
                    :key="i"
                    :class="['gap-3 blur-[2.5px] select-none', i > 0 ? 'hidden sm:flex' : 'flex']"
                  >
                    <span class="flex-shrink-0 w-9 h-9 rounded-full" :style="{ backgroundColor: m.color }"></span>
                    <div class="flex-1 min-w-0 pt-0.5 space-y-[7px]">
                      <div class="h-[9px] rounded-full opacity-90" :style="{ width: m.name, backgroundColor: m.color }"></div>
                      <div v-for="(w, j) in m.lines" :key="j" class="h-[9px] rounded-full bg-white/30" :style="{ width: w }"></div>
                    </div>
                  </div>
                  <div class="absolute inset-x-0 bottom-0 h-28 bg-gradient-to-t from-[#313338] via-[#313338]/85 to-transparent"></div>
                  <div class="absolute inset-x-0 bottom-3.5 flex justify-center">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 ring-1 ring-white/20 px-3 py-1.5 text-[12px] font-semibold text-white">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2" /><path d="M8 11V7a4 4 0 0 1 8 0v4" /></svg>
                      Join to read the chat
                    </span>
                  </div>
                </div>
              </div>
            </div>

            <div class="px-5 pt-4 pb-[max(1rem,env(safe-area-inset-bottom))] sm:px-7 sm:pt-6 sm:pb-6">
              <h2 id="discord-popup-title" class="text-[20px] sm:text-[22px] font-semibold leading-tight tracking-[-0.01em] text-[color:var(--color-ink)]">
                Join the Peptidemap Discord
              </h2>
              <p id="discord-popup-text" class="mt-1.5 text-[14px] sm:text-[14.5px] leading-relaxed text-[color:var(--color-ink-muted)]">
                Ask other researchers about a vendor before you order, and share the codes and price drops you find. Free to join.
              </p>
              <a
                :href="DISCORD_INVITE_URL"
                target="_blank"
                rel="noopener"
                class="ui-focus mt-4 sm:mt-5 flex items-center justify-center gap-2 h-12 rounded-[12px] bg-[#5865F2] hover:bg-[#4752C4] text-white text-[15px] font-semibold shadow-[0_8px_20px_-8px_rgba(88,101,242,0.75)] transition-colors"
                @click="join"
              >
                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path :d="DISCORD_LOGO" /></svg>
                Join the Discord
              </a>
              <button
                type="button"
                class="ui-focus mt-1 sm:mt-2 w-full h-10 rounded-[10px] text-[13px] font-medium text-[color:var(--color-ink-subtle)] hover:text-[color:var(--color-ink-muted)] transition-colors"
                @click="dismiss('later')"
              >
                Maybe later
              </button>
            </div>
          </div>
        </Transition>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { ref, computed, nextTick, onMounted, onUnmounted } from 'vue'
import {
  DISCORD_INVITE_URL,
  discordJoinedNow,
  discordPopupEligible,
  discordTeaserEligible,
  markDiscordPopupShown,
  markDiscordDismissed,
  markDiscordTeaserDismissed,
  markDiscordJoined,
} from '@/composables/useDiscordInvite'

// The Discord popup (Dec 16 2026). Colin asked for "a JOIN THE DISCORD
// popup" in place of the email card, then for a "central popup, closeable,
// with a teaser". It opens once a visit at most: after 30 seconds on a
// page, halfway down it, or when the mouse leaves through the top of the
// window (never in the first 8 seconds). Each of those waits for a real
// mouse, touch or key action first, so a crawler rendering the page never
// gets a popup over the content. It also waits while another overlay (the
// buy window, search, the phone menu) is open. The corner teaser opens it
// at any time. The layout decides which pages get them; useDiscordInvite
// decides which visitors.
defineProps({
  // Pages with a phone sticky bar: the teaser sits above the bar.
  raised: { type: Boolean, default: false },
})
const emit = defineEmits(['joined'])

const DISCORD_LOGO = 'M20.317 4.37a19.791 19.791 0 00-4.885-1.515.074.074 0 00-.079.037c-.21.375-.444.864-.608 1.25a18.27 18.27 0 00-5.487 0 12.64 12.64 0 00-.617-1.25.077.077 0 00-.079-.037A19.736 19.736 0 003.677 4.37a.07.07 0 00-.032.027C.533 9.046-.32 13.58.099 18.057a.082.082 0 00.031.057 19.9 19.9 0 005.993 3.03.078.078 0 00.084-.028c.462-.63.874-1.295 1.226-1.994a.076.076 0 00-.041-.106 13.107 13.107 0 01-1.872-.892.077.077 0 01-.008-.128 10.2 10.2 0 00.372-.292.074.074 0 01.077-.01c3.928 1.793 8.18 1.793 12.062 0a.074.074 0 01.078.01c.12.098.246.198.373.292a.077.077 0 01-.006.127 12.299 12.299 0 01-1.873.892.077.077 0 00-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 00.084.028 19.839 19.839 0 006.002-3.03.077.077 0 00.032-.054c.5-5.177-.838-9.674-3.549-13.66a.061.061 0 00-.031-.03z'
// Stand-ins for other members' messages: coloured shapes, blurred.
const BLURRED = [
  { color: '#F0B232', name: '34%', lines: ['92%', '58%'] },
  { color: '#23A55A', name: '26%', lines: ['74%'] },
]
const SHOW_AFTER_MS = 30000
const ARM_MS = 8000
const RETRY_MS = 10000
const TEASER_AFTER_MS = 3000
const ENGAGE_EVENTS = ['pointermove', 'pointerdown', 'touchstart', 'keydown', 'wheel']

const mounted = ref(false) // the overlay is on the page
const open = ref(false) // the backdrop and the panel are showing
const panel = ref(null)
let showTimer = null
let armTimer = null
let retryTimer = null
let armed = false
let engaged = false
let due = '' // a trigger fired before the visitor did anything
let lastFocus = null
let savedOverflow = ''
let teaserTimer = null

const teaserOn = ref(false) // the corner teaser is wanted on this page
const teaserVisible = computed(() => teaserOn.value && !mounted.value && !discordJoinedNow.value)

// The buy window, search and the phone menu cover the middle of the
// screen or lock scrolling; never open on top of them.
function anotherOverlayOpen() {
  if (document.body.style.overflow === 'hidden') return true
  const el = document.elementFromPoint(window.innerWidth / 2, window.innerHeight / 2)
  for (let n = el; n && n !== document.body && n !== document.documentElement; n = n.parentElement) {
    if (getComputedStyle(n).position !== 'fixed') continue
    const r = n.getBoundingClientRect()
    if (r.width >= window.innerWidth * 0.9 && r.height >= window.innerHeight * 0.9) return true
  }
  return false
}

function openPopup(via) {
  stopWatching()
  lastFocus = document.activeElement
  savedOverflow = document.body.style.overflow
  document.body.style.overflow = 'hidden'
  mounted.value = true
  open.value = true
  markDiscordPopupShown(via)
  nextTick(() => panel.value?.focus({ preventScroll: true }))
}

// via: timer | scroll | exit
function tryShow(via) {
  if (mounted.value) return
  if (!discordPopupEligible()) {
    stopWatching()
    return
  }
  if (!engaged) {
    due = via
    return
  }
  if (anotherOverlayOpen()) {
    clearTimeout(retryTimer)
    retryTimer = setTimeout(() => tryShow(via), RETRY_MS)
    return
  }
  openPopup(via)
}

// A click on the teaser opens the popup whatever the timers say.
function openFromTeaser() {
  if (!mounted.value) openPopup('teaser')
}

function hideTeaser() {
  teaserOn.value = false
  markDiscordTeaserDismissed()
}

function onClosed() {
  mounted.value = false
  document.body.style.overflow = savedOverflow
  if (lastFocus && typeof lastFocus.focus === 'function') lastFocus.focus({ preventScroll: true })
}

function dismiss(how) {
  if (!open.value) return
  open.value = false
  markDiscordDismissed(how)
  if (discordTeaserEligible()) teaserOn.value = true
}

function join() {
  open.value = false
  teaserOn.value = false
  markDiscordJoined('popup')
  emit('joined')
}

function onScroll() {
  if (!armed) return
  const doc = document.documentElement
  const room = doc.scrollHeight - window.innerHeight
  if (room > 0 && window.scrollY / room >= 0.5) tryShow('scroll')
}

// Leaving through the top of the window: off to the tabs or the address bar.
function onMouseOut(e) {
  if (armed && !e.relatedTarget && e.clientY <= 0) tryShow('exit')
}

function onEngage() {
  if (engaged) return
  engaged = true
  ENGAGE_EVENTS.forEach((t) => window.removeEventListener(t, onEngage))
  if (due) tryShow(due)
}

function onKeydown(e) {
  if (e.key === 'Escape' && open.value) {
    e.preventDefault()
    dismiss('escape')
  }
}

// Keep Tab inside the popup while it is open.
function onPanelKeydown(e) {
  if (e.key !== 'Tab' || !panel.value) return
  const items = [...panel.value.querySelectorAll('a[href], button:not([disabled])')]
    .filter((el) => el.offsetParent !== null)
  if (!items.length) return
  const first = items[0]
  const last = items[items.length - 1]
  if (e.shiftKey && (document.activeElement === first || document.activeElement === panel.value)) {
    e.preventDefault()
    last.focus()
  } else if (!e.shiftKey && document.activeElement === last) {
    e.preventDefault()
    first.focus()
  }
}

function stopWatching() {
  clearTimeout(showTimer)
  clearTimeout(armTimer)
  clearTimeout(retryTimer)
  window.removeEventListener('scroll', onScroll)
  document.removeEventListener('mouseout', onMouseOut)
  ENGAGE_EVENTS.forEach((t) => window.removeEventListener(t, onEngage))
}

onMounted(() => {
  window.addEventListener('keydown', onKeydown)
  if (discordTeaserEligible()) teaserTimer = setTimeout(() => { teaserOn.value = true }, TEASER_AFTER_MS)
  if (!discordPopupEligible()) return
  ENGAGE_EVENTS.forEach((t) => window.addEventListener(t, onEngage, { passive: true }))
  showTimer = setTimeout(() => tryShow('timer'), SHOW_AFTER_MS)
  armTimer = setTimeout(() => { armed = true; onScroll() }, ARM_MS)
  window.addEventListener('scroll', onScroll, { passive: true })
  document.addEventListener('mouseout', onMouseOut)
})

onUnmounted(() => {
  clearTimeout(teaserTimer)
  stopWatching()
  window.removeEventListener('keydown', onKeydown)
  if (mounted.value) document.body.style.overflow = savedOverflow
})
</script>
