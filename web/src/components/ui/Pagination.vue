<script setup lang="ts">
import { computed } from 'vue'

interface Meta {
  current_page: number
  last_page: number
  total: number
  from: number | null
  to: number | null
}

const props = defineProps<{ meta: Meta }>()
const emit = defineEmits<{ change: [page: number] }>()

const isFirst = computed(() => props.meta.current_page <= 1)
const isLast = computed(() => props.meta.current_page >= props.meta.last_page)
const fromVal = computed(() => props.meta.from ?? 0)
const toVal = computed(() => props.meta.to ?? 0)

function go(page: number) {
  if (page < 1 || page > props.meta.last_page) return
  emit('change', page)
}
</script>

<template>
  <div
    class="flex flex-col items-center justify-between gap-3 border-t border-slate-200 px-4 py-3 sm:flex-row"
  >
    <p class="text-sm text-slate-600 tabular-nums">
      Menampilkan {{ fromVal }}–{{ toVal }} dari {{ props.meta.total }}
    </p>
    <div class="flex items-center gap-2">
      <button
        type="button"
        data-test="prev"
        :disabled="isFirst"
        class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 disabled:cursor-not-allowed disabled:opacity-50"
        @click="go(props.meta.current_page - 1)"
      >
        Sebelumnya
      </button>
      <span class="px-2 text-sm text-slate-600 tabular-nums">
        Halaman {{ props.meta.current_page }} dari {{ props.meta.last_page }}
      </span>
      <button
        type="button"
        data-test="next"
        :disabled="isLast"
        class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 disabled:cursor-not-allowed disabled:opacity-50"
        @click="go(props.meta.current_page + 1)"
      >
        Berikutnya
      </button>
    </div>
  </div>
</template>
