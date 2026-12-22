<template>
  <div>
    <div v-if="!editing" class="flex items-center gap-x-3 gap-y-1 flex-wrap">
      <a :href="`mailto:${current}`" class="text-sm text-[color:var(--color-accent-600)] hover:underline break-all">{{ current }}</a>
      <button type="button" class="text-[12px] font-semibold text-[color:var(--color-accent-600)] hover:underline" @click="start">{{ changeLabel }}</button>
      <span v-if="saved" class="text-[12px] text-emerald-700" role="status">Saved</span>
    </div>
    <!-- No <form> here: the vendor edit page wraps its tabs in one, and a
         nested form would make Enter save the whole vendor instead. -->
    <div v-else class="flex items-center gap-2 flex-wrap">
      <input
        ref="input"
        v-model="draft"
        type="email"
        autocomplete="off"
        :aria-label="`New login email for ${vendorName || 'this vendor'}`"
        class="w-full sm:w-72 h-9 px-3 text-sm border border-[color:var(--color-hairline)] focus:border-[color:var(--color-accent-500)] focus:outline-none focus:ring-2 focus:ring-[color:var(--color-accent-500)]/15"
        @keydown.enter.prevent="save"
        @keydown.esc.prevent="cancel"
      />
      <button
        type="button"
        :disabled="busy"
        class="h-9 px-4 text-[12px] font-semibold text-white bg-[color:var(--color-accent-600)] hover:bg-[color:var(--color-accent-700)] disabled:opacity-50 disabled:cursor-not-allowed"
        @click="save"
      >
        {{ busy ? 'Saving…' : 'Save' }}
      </button>
      <button type="button" :disabled="busy" class="h-9 px-1 text-[12px] text-[color:var(--color-ink-muted)] hover:underline" @click="cancel">Cancel</button>
    </div>
    <p v-if="error" class="text-[11px] text-[color:var(--color-danger)] mt-1" role="alert">{{ error }}</p>
    <p v-if="hint" class="text-[11px] text-[color:var(--color-ink-subtle)] mt-1">They sign in with this, and our emails to them go here.</p>
  </div>
</template>

<script setup>
// The email a vendor signs in with, which staff can change (Dec 2026).
// Saves on its own, without reloading the page, so unsaved edits in the
// vendor form around it stay put.
import { nextTick, ref, watch } from 'vue'
import axios from 'axios'

const props = defineProps({
  brandId: { type: Number, required: true },
  email: { type: String, default: '' },
  vendorName: { type: String, default: '' },
  changeLabel: { type: String, default: 'Change' },
  hint: { type: Boolean, default: true },
})

const emit = defineEmits(['saved'])

const current = ref(props.email)
const draft = ref('')
const editing = ref(false)
const busy = ref(false)
const saved = ref(false)
const error = ref('')
const input = ref(null)

watch(() => props.email, (value) => {
  if (!editing.value) current.value = value
})

function start() {
  draft.value = current.value || ''
  error.value = ''
  saved.value = false
  editing.value = true
  nextTick(() => input.value?.select())
}

function cancel() {
  if (busy.value) return
  editing.value = false
  error.value = ''
}

async function save() {
  if (busy.value) return
  const address = draft.value.trim()
  if (!address) {
    error.value = 'Enter an email address.'
    return
  }
  busy.value = true
  error.value = ''
  try {
    const { data } = await axios.post(`/admin/vendors/${props.brandId}/login-email`, { login_email: address })
    current.value = data.email
    editing.value = false
    saved.value = true
    emit('saved', data.email)
  } catch (e) {
    error.value = messageFrom(e)
  } finally {
    busy.value = false
  }
}

function messageFrom(e) {
  const data = e?.response?.data
  const first = data?.errors ? Object.values(data.errors)[0] : null
  if (first) return Array.isArray(first) ? first[0] : String(first)
  if (e?.response?.status === 419) return 'Your session expired. Reload the page and try again.'
  return data?.message || 'Could not save. Try again.'
}
</script>
