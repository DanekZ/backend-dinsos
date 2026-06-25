<script setup lang="ts">
interface Column {
  key: string
  label: string
  align?: 'left' | 'right' | 'center'
  format?: (value: any, row: any) => string
}

const props = withDefaults(
  defineProps<{
    columns: Column[]
    rows: any[]
    loading?: boolean
    emptyText?: string
  }>(),
  { loading: false, emptyText: 'Tidak ada data untuk ditampilkan.' },
)

defineSlots<{ actions(props: { row: any }): any; empty(): any; [key: string]: any }>()

function alignClass(align?: string) {
  if (align === 'right') return 'text-right'
  if (align === 'center') return 'text-center'
  return 'text-left'
}

function cellValue(col: Column, row: any) {
  const raw = row[col.key]
  return col.format ? col.format(raw, row) : raw
}
</script>

<template>
  <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white shadow-sm">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
      <thead class="bg-slate-50">
        <tr>
          <th
            v-for="col in props.columns"
            :key="col.key"
            scope="col"
            class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500"
            :class="alignClass(col.align)"
          >
            {{ col.label }}
          </th>
          <th
            v-if="$slots.actions"
            scope="col"
            class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-500"
          >
            Aksi
          </th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <tr v-if="props.loading" data-test="table-loading">
          <td :colspan="props.columns.length + ($slots.actions ? 1 : 0)" class="px-4 py-10">
            <div class="flex items-center justify-center gap-3 text-slate-500">
              <span
                class="h-5 w-5 animate-spin rounded-full border-2 border-slate-300 border-t-teal-600"
                aria-hidden="true"
              ></span>
              <span>Memuat data…</span>
            </div>
          </td>
        </tr>
        <tr v-else-if="props.rows.length === 0">
          <td
            :colspan="props.columns.length + ($slots.actions ? 1 : 0)"
            class="px-4 py-12 text-center text-slate-500"
          >
            <slot name="empty">{{ props.emptyText }}</slot>
          </td>
        </tr>
        <tr
          v-else
          v-for="(row, idx) in props.rows"
          :key="idx"
          class="data-row transition-colors hover:bg-slate-50"
        >
          <td
            v-for="col in props.columns"
            :key="col.key"
            class="px-4 py-3 text-slate-700 tabular-nums"
            :class="alignClass(col.align)"
          >
            <slot :name="`cell-${col.key}`" :row="row" :value="cellValue(col, row)">{{ cellValue(col, row) }}</slot>
          </td>
          <td v-if="$slots.actions" class="px-4 py-3 text-right">
            <slot name="actions" :row="row" />
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
