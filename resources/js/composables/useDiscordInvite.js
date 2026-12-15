// The Peptidemap Discord invite and who still gets the popup and its
// corner teaser (Dec 16 2026). Joining from the popup, the top bar or the
// footer stops both for good. Closing the popup pauses it opening by
// itself for 30 days (it opens at most once a visit); the teaser's own ×
// hides the teaser for 30 days. No storage means neither shows, rather
// than both on every page.
import { ref } from 'vue'

export const DISCORD_INVITE_URL = 'https://discord.gg/uYj2M9XKa5'

const JOINED_KEY = 'pmap.discord.joined'
const DISMISS_KEY = 'pmap.discord-popup.dismissed'
const TEASER_DISMISS_KEY = 'pmap.discord-teaser.dismissed'
const VISIT_KEY = 'pmap.discord-popup.shown' // sessionStorage
// The small Discord toast this popup replaced stored its closes here.
const OLD_TOAST_DISMISS_KEY = 'pmap.discord-toast.dismissed'
const DISMISS_MS = 30 * 86400 * 1000

export function discordJoined() {
  if (typeof window === 'undefined') return false
  try {
    return !!localStorage.getItem(JOINED_KEY)
  } catch {
    return false
  }
}

export function discordPopupEligible() {
  if (typeof window === 'undefined') return false
  try {
    if (localStorage.getItem(JOINED_KEY) || sessionStorage.getItem(VISIT_KEY)) return false
    const dismissedAt = Math.max(
      Number(localStorage.getItem(DISMISS_KEY) || 0),
      Number(localStorage.getItem(OLD_TOAST_DISMISS_KEY) || 0),
    )
    return !dismissedAt || Date.now() - dismissedAt > DISMISS_MS
  } catch {
    return false
  }
}

export function discordTeaserEligible() {
  if (typeof window === 'undefined') return false
  try {
    if (localStorage.getItem(JOINED_KEY)) return false
    const dismissedAt = Number(localStorage.getItem(TEASER_DISMISS_KEY) || 0)
    return !dismissedAt || Date.now() - dismissedAt > DISMISS_MS
  } catch {
    return false
  }
}

// via: timer | scroll | exit | teaser
export function markDiscordPopupShown(via) {
  try { sessionStorage.setItem(VISIT_KEY, String(Date.now())) } catch {}
  trackDiscord('discord_popup_shown', { via })
}

// how: close | later | backdrop | escape
export function markDiscordDismissed(how) {
  try { localStorage.setItem(DISMISS_KEY, String(Date.now())) } catch {}
  trackDiscord('discord_popup_dismissed', { how })
}

export function markDiscordTeaserDismissed() {
  try { localStorage.setItem(TEASER_DISMISS_KEY, String(Date.now())) } catch {}
  trackDiscord('discord_teaser_dismissed')
}

// Joined in this tab, from any invite: the teaser goes at once.
export const discordJoinedNow = ref(false)

// from: popup | bar | footer
export function markDiscordJoined(from) {
  discordJoinedNow.value = true
  try { localStorage.setItem(JOINED_KEY, String(Date.now())) } catch {}
  trackDiscord('discord_join', { from })
}

export function trackDiscord(event, params = {}) {
  try {
    const payload = { page_path: window.location.pathname, ...params }
    if (typeof window.gtag === 'function') window.gtag('event', event, payload)
    ;(window.dataLayer = window.dataLayer || []).push({ event: `pmap_${event}`, ...payload })
  } catch { /* analytics never blocks the invite */ }
}
