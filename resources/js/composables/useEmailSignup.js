// Email signups (Dec 2026): the footer form, the slide-in and the
// "email me when prices drop" boxes all post to /api/subscribe, which
// sends a confirmation email first (double opt-in).
//
// `website` is a honeypot: the input is hidden from people, so only bots
// fill it in, and the server then stores nothing.

import { ref } from 'vue'

const DONE_KEY = 'pmap.email-capture.done'
const DISMISS_KEY = 'pmap.email-capture.dismissed'
const DISMISS_MS = 14 * 86400 * 1000

// Whether the slide-in may show for this visitor: never after a signup
// anywhere on the site, and not for 14 days after a dismissal. No storage
// means no slide-in, rather than one on every page.
export function emailCaptureEligible() {
  if (typeof window === 'undefined') return false
  try {
    if (localStorage.getItem(DONE_KEY)) return false
    const dismissedAt = Number(localStorage.getItem(DISMISS_KEY) || 0)
    return !dismissedAt || Date.now() - dismissedAt > DISMISS_MS
  } catch {
    return false
  }
}

export function markEmailCaptureDismissed() {
  try { localStorage.setItem(DISMISS_KEY, String(Date.now())) } catch {}
}

function markEmailCaptureDone() {
  try { localStorage.setItem(DONE_KEY, String(Date.now())) } catch {}
}

function track(event, params) {
  try {
    if (typeof window.gtag === 'function') window.gtag('event', event, params)
    ;(window.dataLayer = window.dataLayer || []).push({ event: `pmap_${event}`, ...params })
  } catch { /* analytics never blocks a signup */ }
}

// source: footer | slide_in | compare | coupon
// alert:  { kind: 'compound' | 'vendor', slug } for a price alert
export function useEmailSignup(source) {
  const email = ref('')
  const website = ref('')
  const loading = ref(false)
  // null until sent; then 'confirm' (check your inbox), 'subscribed'
  // (already confirmed) or 'error'.
  const status = ref(null)
  const message = ref('')

  async function submit({ alert = null, weekly = null } = {}) {
    if (loading.value || !email.value.trim()) return status.value
    loading.value = true
    message.value = ''
    const body = {
      email: email.value.trim(),
      source,
      website: website.value,
      path: typeof window !== 'undefined' ? window.location.pathname : null,
    }
    if (alert) body.alert = alert
    if (weekly !== null) body.weekly = weekly

    try {
      const res = await fetch('/api/subscribe', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(body),
      })
      const data = await res.json().catch(() => ({}))
      if (res.ok && data.ok) {
        status.value = data.status === 'subscribed' ? 'subscribed' : 'confirm'
        message.value = data.message || 'Almost done: check your inbox and click the link to confirm.'
        email.value = ''
        markEmailCaptureDone()
        track('generate_lead', { lead_source: source, alert_kind: alert?.kind || null })
      } else {
        status.value = 'error'
        message.value = data.errors?.email?.[0] || data.message || 'Something went wrong. Please try again.'
      }
    } catch {
      status.value = 'error'
      message.value = 'Network error. Please try again.'
    }
    loading.value = false
    return status.value
  }

  return { email, website, loading, status, message, submit, track }
}
