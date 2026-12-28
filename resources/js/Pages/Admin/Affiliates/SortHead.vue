<template>
  <th class="px-3 py-2.5" :class="right ? 'text-right' : ''" :aria-sort="active ? (dir === 'asc' ? 'ascending' : 'descending') : 'none'">
    <button
      type="button"
      @click="$emit('sort', column)"
      class="inline-flex items-center gap-1 whitespace-nowrap uppercase tracking-wider font-semibold hover:text-gray-900"
      :class="active ? 'text-indigo-700' : ''"
    >
      <span>{{ label }}</span>
      <span aria-hidden="true" class="w-2 text-[9px]" :class="active ? '' : 'text-gray-300'">{{ active && dir === 'asc' ? '▲' : '▼' }}</span>
    </button>
  </th>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  label: String,
  column: String,
  sort: String,
  dir: String,
  right: Boolean,
})
defineEmits(['sort'])

const active = computed(() => props.sort === props.column)
</script>
