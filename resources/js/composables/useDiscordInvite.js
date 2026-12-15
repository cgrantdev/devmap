// The Peptidemap Discord invite and who still gets asked to join (Dec 16
// 2026). Joining from the corner card, the top bar or the footer stops
// the card for good; closing the card pauses it for 30 days. No storage
// means no card, rather than one on every page.

export const DISCORD_INVITE_URL = 'https://discord.gg/uYj2M9XKa5'

const JOINED_KEY = 'pmap.discord.joined'
const DISMISS_KEY = 'pmap.discord-card.dismissed'
// The small Discord toast this card replaced stored its closes here.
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

export function discordCardEligible() {
  if (typeof window === 'undefined') return false
  try {
    if (localStorage.getItem(JOINED_KEY)) return false
    const dismissedAt = Math.max(
      Number(localStorage.getItem(DISMISS_KEY) || 0),
      Number(localStorage.getItem(OLD_TOAST_DISMISS_KEY) || 0),
    )
    return !dismissedAt || Date.now() - dismissedAt > DISMISS_MS
  } catch {
    return false
  }
}

export function markDiscordDismissed() {
  try { localStorage.setItem(DISMISS_KEY, String(Date.now())) } catch {}
  trackDiscord('discord_card_dismissed')
}

// from: card | bar | footer
export function markDiscordJoined(from) {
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
