<template>
  <ModernLayout>
    <Head>
      <title>{{ title }} | Peptidemap</title>
      <meta name="robots" content="noindex, nofollow" />
    </Head>

    <section class="max-w-[600px] mx-auto px-4 sm:px-5 pt-12 pb-20">
      <div class="rounded-[16px] border border-[color:var(--color-hairline)] bg-white p-6 sm:p-8">
        <div class="text-[11px] uppercase tracking-[0.12em] font-semibold text-[color:var(--color-accent-700)]">Peptidemap email</div>
        <h1 class="mt-2 ui-display text-[26px] sm:text-[30px] leading-[1.15] font-semibold tracking-[-0.01em] text-[color:var(--color-ink)]">{{ title }}</h1>

        <!-- Confirmed -->
        <template v-if="state === 'confirmed'">
          <p class="mt-3 text-[15px] leading-relaxed text-[color:var(--color-ink-muted)]">
            Thanks<template v-if="email">, {{ email }} is confirmed</template>. Here's what you'll get:
          </p>
          <ul class="mt-4 space-y-2 text-[14.5px] text-[color:var(--color-ink)]">
            <li v-if="weekly" class="flex gap-2"><span class="text-[color:var(--color-accent-700)]" aria-hidden="true">✓</span> The weekly email: the biggest price drops, sales and new vendor codes.</li>
            <li v-for="a in alerts" :key="a.id" class="flex gap-2">
              <span class="text-[color:var(--color-accent-700)]" aria-hidden="true">✓</span>
              <span>An email when <a :href="a.url" class="font-medium text-[color:var(--color-accent-700)] hover:underline">{{ a.name }}</a> prices drop.</span>
            </li>
            <li v-if="!weekly && !alerts.length" class="text-[color:var(--color-ink-muted)]">Nothing is switched on for this address right now.</li>
          </ul>
          <div class="mt-6 flex flex-wrap gap-2">
            <a href="/compare" class="ui-focus inline-flex items-center h-10 px-4 rounded-[10px] text-[14px] font-semibold text-white bg-gradient-to-b from-[#0284C7] to-[#0369A1]">Compare prices</a>
            <a href="/deals" class="ui-focus inline-flex items-center h-10 px-4 rounded-[10px] text-[14px] font-semibold text-[color:var(--color-ink)] border border-[color:var(--color-hairline)] hover:border-[color:var(--color-ink-subtle)]">See today's deals</a>
          </div>
        </template>

        <!-- Expired confirmation link -->
        <template v-else-if="state === 'expired'">
          <p class="mt-3 text-[15px] leading-relaxed text-[color:var(--color-ink-muted)]">
            Confirmation links work for 14 days. Enter your email and we'll send a new one.
          </p>
          <form v-if="signup.status.value !== 'confirm' && signup.status.value !== 'subscribed'" class="mt-4 flex gap-2" @submit.prevent="signup.submit()">
            <label for="resend-email" class="sr-only">Email address</label>
            <input id="resend-email" v-model="signup.email.value" type="email" required autocomplete="email" placeholder="you@example.com" class="min-w-0 flex-1 h-11 px-3.5 rounded-[10px] border border-[color:var(--color-hairline)] text-[15px] focus:outline-none focus:border-[color:var(--color-accent-500)] focus:ring-2 focus:ring-[color:var(--color-accent-100)]" />
            <div class="absolute -left-[9999px] w-px h-px overflow-hidden" aria-hidden="true">
              <label>Website <input v-model="signup.website.value" type="text" name="website" tabindex="-1" autocomplete="off" /></label>
            </div>
            <button type="submit" :disabled="signup.loading.value" class="ui-focus flex-shrink-0 h-11 px-4 rounded-[10px] text-[14px] font-semibold text-white bg-gradient-to-b from-[#0284C7] to-[#0369A1] disabled:opacity-60">Send a new link</button>
          </form>
          <p v-if="signup.message.value" :class="['mt-3 text-[14px]', signup.status.value === 'error' ? 'text-red-600' : 'text-[color:var(--color-ink)]']" role="status">{{ signup.message.value }}</p>
        </template>

        <!-- Unsubscribe: a button, so a link scanner cannot unsubscribe anyone -->
        <template v-else-if="state === 'unsubscribe'">
          <p class="mt-3 text-[15px] leading-relaxed text-[color:var(--color-ink-muted)]">
            <template v-if="email">For {{ email }}. </template>{{ unsubscribeIntro }}
          </p>
          <div class="mt-5 flex flex-col sm:flex-row gap-2">
            <button
              v-if="scope !== 'all'"
              type="button"
              :disabled="busy"
              class="ui-focus inline-flex items-center justify-center h-11 px-5 rounded-[10px] text-[14px] font-semibold text-white bg-[color:var(--color-ink)] hover:bg-black disabled:opacity-60"
              @click="send(narrowPayload)"
            >{{ narrowLabel }}</button>
            <button
              type="button"
              :disabled="busy"
              :class="[
                'ui-focus inline-flex items-center justify-center h-11 px-5 rounded-[10px] text-[14px] font-semibold disabled:opacity-60',
                scope === 'all'
                  ? 'text-white bg-[color:var(--color-ink)] hover:bg-black'
                  : 'text-[color:var(--color-ink)] border border-[color:var(--color-hairline)] hover:border-[color:var(--color-ink-subtle)]',
              ]"
              @click="send({ list: 'all' })"
            >Stop all Peptidemap email</button>
          </div>
        </template>

        <!-- Unsubscribed -->
        <template v-else-if="state === 'unsubscribed'">
          <p class="mt-3 text-[15px] leading-relaxed text-[color:var(--color-ink-muted)]">{{ doneText }}</p>
          <ul v-if="weekly || alerts.length" class="mt-4 space-y-1.5 text-[14px] text-[color:var(--color-ink-muted)]">
            <li class="font-medium text-[color:var(--color-ink)]">Still on:</li>
            <li v-if="weekly">The weekly email</li>
            <li v-for="a in alerts" :key="a.id">Price alerts for {{ a.name }}</li>
          </ul>
          <a href="/" class="mt-6 inline-flex text-[14px] font-semibold text-[color:var(--color-accent-700)] hover:underline">Back to Peptidemap</a>
        </template>

        <!-- Unknown link -->
        <template v-else>
          <p class="mt-3 text-[15px] leading-relaxed text-[color:var(--color-ink-muted)]">
            This link doesn't match an email on our list. It may have been copied in part. To stop emails, use the unsubscribe link at the bottom of any Peptidemap email.
          </p>
          <a href="/" class="mt-6 inline-flex text-[14px] font-semibold text-[color:var(--color-accent-700)] hover:underline">Back to Peptidemap</a>
        </template>
      </div>
    </section>
  </ModernLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import ModernLayout from '../Layouts/ModernLayout.vue'
import { useEmailSignup } from '@/composables/useEmailSignup'

// Where the confirm and unsubscribe links in Peptidemap emails land
// (NewsletterController). Never indexed.
const props = defineProps({
  state: { type: String, required: true }, // confirmed, expired, invalid, unsubscribe, unsubscribed
  email: { type: String, default: null }, // masked
  weekly: { type: Boolean, default: false },
  alerts: { type: Array, default: () => [] },
  scope: { type: String, default: null }, // all, weekly, alerts, alert
  alert: { type: Object, default: null },
  action: { type: String, default: null },
})

const signup = useEmailSignup('footer')
const busy = ref(false)

const title = computed(() => ({
  confirmed: "You're confirmed",
  expired: 'This link has expired',
  unsubscribe: 'Unsubscribe',
  unsubscribed: "You're unsubscribed",
}[props.state] || 'Link not found'))

const unsubscribeIntro = computed(() => {
  if (props.scope === 'weekly') return 'Stop the weekly email, or every email from Peptidemap.'
  if (props.scope === 'alerts') return 'Stop your price alerts, or every email from Peptidemap.'
  if (props.scope === 'alert' && props.alert) return `Stop alerts for ${props.alert.name}, or every email from Peptidemap.`
  return 'You will get no more email from Peptidemap.'
})

const narrowLabel = computed(() => {
  if (props.scope === 'weekly') return 'Stop the weekly email'
  if (props.scope === 'alerts') return 'Stop all price alerts'
  return props.alert ? `Stop alerts for ${props.alert.name}` : 'Stop this alert'
})

const narrowPayload = computed(() => {
  if (props.scope === 'weekly') return { list: 'weekly' }
  if (props.scope === 'alerts') return { list: 'alerts' }
  return props.alert ? { alert: props.alert.id } : { list: 'alerts' }
})

const doneText = computed(() => {
  if (props.scope === 'weekly') return "You won't get the weekly email any more."
  if (props.scope === 'alerts') return "You won't get price alerts any more."
  if (props.scope === 'alert') return props.alert?.name ? `You won't get alerts for ${props.alert.name} any more.` : 'That alert is already off.'
  return "You won't get any more email from Peptidemap. If you change your mind, sign up again any time."
})

function send(payload) {
  if (!props.action || busy.value) return
  busy.value = true
  router.post(props.action, payload, {
    preserveScroll: true,
    onFinish: () => { busy.value = false },
  })
}
</script>
