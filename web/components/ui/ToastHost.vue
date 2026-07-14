<script setup lang="ts">
import { useToast } from '~/composables/useToast'

const { toasts, dismiss } = useToast()

const styleMap: Record<string, string> = {
  success: 'border-green-200 bg-green-50 text-green-800',
  error: 'border-red-200 bg-red-50 text-red-800',
}
</script>

<template>
  <div class="pointer-events-none fixed right-4 top-4 z-50 flex w-80 flex-col gap-2">
    <div
      v-for="t in toasts"
      :key="t.id"
      class="pointer-events-auto flex items-start justify-between gap-3 rounded-lg border px-4 py-3 text-sm shadow-md"
      :class="styleMap[t.type]"
      role="status"
    >
      <span>{{ t.message }}</span>
      <button
        type="button"
        class="text-current/70 transition-colors hover:text-current"
        aria-label="Tutup notifikasi"
        @click="dismiss(t.id)"
      >
        ✕
      </button>
    </div>
  </div>
</template>
