<script setup lang="ts">
import { computed } from 'vue'
import { statusLabel } from '~/utils/format'

const props = withDefaults(
  defineProps<{
    status: string
    kind?: 'disbursement' | 'aktif' | 'import'
  }>(),
  { kind: 'disbursement' },
)

const colorMap: Record<string, string> = {
  // disbursement
  disalurkan: 'bg-green-100 text-green-800 ring-green-200',
  pending: 'bg-amber-100 text-amber-800 ring-amber-200',
  gagal: 'bg-red-100 text-red-800 ring-red-200',
  dibatalkan: 'bg-slate-100 text-slate-700 ring-slate-200',
  // import batch
  uploaded: 'bg-blue-100 text-blue-800 ring-blue-200',
  preview: 'bg-amber-100 text-amber-800 ring-amber-200',
  committed: 'bg-green-100 text-green-800 ring-green-200',
  failed: 'bg-red-100 text-red-800 ring-red-200',
  // aktif boolean-ish
  aktif: 'bg-green-100 text-green-800 ring-green-200',
  nonaktif: 'bg-slate-100 text-slate-700 ring-slate-200',
}

const labelMap: Record<string, string> = {
  uploaded: 'Diunggah',
  preview: 'Pratinjau',
  committed: 'Selesai',
  failed: 'Gagal',
  aktif: 'Aktif',
  nonaktif: 'Nonaktif',
}

const colorClass = computed(() => colorMap[props.status] ?? 'bg-slate-100 text-slate-700 ring-slate-200')
const text = computed(() => {
  if (props.kind === 'disbursement') return statusLabel[props.status] ?? props.status
  return labelMap[props.status] ?? props.status
})
</script>

<template>
  <span
    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset"
    :class="colorClass"
  >
    {{ text }}
  </span>
</template>
