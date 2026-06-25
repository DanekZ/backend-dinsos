<script setup lang="ts">
import { ref, reactive, watch, onMounted, computed } from 'vue'
import { api } from '@/lib/api'
import PublicLayout from '@/layouts/PublicLayout.vue'
import DataTable from '@/components/ui/DataTable.vue'
import Pagination from '@/components/ui/Pagination.vue'
import StatusBadge from '@/components/ui/StatusBadge.vue'
import FormField from '@/components/ui/FormField.vue'
import { jenisBansosLabel } from '@/lib/format'

interface PenerimaRow {
  nama_mask: string
  kelurahan: string
  program: string
  jenis: string
  periode: string
  status: string
}

interface Meta {
  current_page: number
  last_page: number
  from: number | null
  to: number | null
  total: number
  per_page: number
}

const rows = ref<PenerimaRow[]>([])
const loading = ref(false)
const meta = ref<Meta>({
  current_page: 1,
  last_page: 1,
  from: null,
  to: null,
  total: 0,
  per_page: 15,
})

const page = ref(1)
const filters = reactive({
  jenis: '',
  kelurahan_id: '',
  periode: '',
})

const columns = [
  { key: 'nama_mask', label: 'Nama (disamarkan)' },
  { key: 'kelurahan', label: 'Kelurahan' },
  { key: 'program', label: 'Program' },
  { key: 'periode', label: 'Periode' },
  { key: 'status', label: 'Status' },
]

// Jenis options derived from the shared label map (real enum keys, Bahasa labels).
const jenisOptions = Object.entries(jenisBansosLabel).map(([value, label]) => ({ value, label }))

const hasActiveFilters = computed(
  () => !!(filters.jenis || filters.kelurahan_id || filters.periode),
)

function buildParams() {
  const params: Record<string, unknown> = { page: page.value }
  if (filters.jenis) params.jenis = filters.jenis
  if (filters.kelurahan_id) params.kelurahan_id = filters.kelurahan_id
  if (filters.periode) params.periode = filters.periode
  return params
}

async function load() {
  loading.value = true
  try {
    const { data } = await api.get('/public/penerima', { params: buildParams() })
    rows.value = data.data
    meta.value = data.meta
  } finally {
    loading.value = false
  }
}

// Any filter change resets to page 1 then reloads.
watch(
  () => ({ ...filters }),
  () => {
    page.value = 1
    load()
  },
)

function onPageChange(next: number) {
  page.value = next
  load()
}

function resetFilters() {
  filters.jenis = ''
  filters.kelurahan_id = ''
  filters.periode = ''
}

onMounted(load)
</script>

<template>
  <PublicLayout>
    <section class="mx-auto w-full max-w-6xl px-4 py-10">
      <header class="mb-6">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Data Penerima Bansos</h1>
        <p class="mt-1 text-sm text-slate-600">
          Daftar penerima bantuan sosial di Kota Bontang yang dipublikasikan untuk transparansi.
        </p>
        <p
          class="mt-3 inline-flex items-start gap-2 rounded-lg bg-teal-50 px-3 py-2 text-sm text-teal-800 ring-1 ring-inset ring-teal-200"
          data-test="pdp-note"
        >
          <span>Nama disamarkan demi perlindungan data pribadi (UU PDP).</span>
        </p>
      </header>

      <!-- Filters -->
      <form
        class="mb-6 grid grid-cols-1 gap-4 rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4"
        @submit.prevent
      >
        <FormField label="Jenis bantuan">
          <template #default="{ id }">
            <select
              :id="id"
              v-model="filters.jenis"
              data-test="filter-jenis"
              class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
            >
              <option value="">Semua jenis</option>
              <option v-for="opt in jenisOptions" :key="opt.value" :value="opt.value">
                {{ opt.label }}
              </option>
            </select>
          </template>
        </FormField>

        <FormField label="Periode (YYYY-MM)">
          <template #default="{ id }">
            <input
              :id="id"
              v-model="filters.periode"
              type="text"
              inputmode="numeric"
              placeholder="2026-06"
              data-test="filter-periode"
              class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
            />
          </template>
        </FormField>

        <div class="flex items-end">
          <button
            v-if="hasActiveFilters"
            type="button"
            data-test="reset-filters"
            class="rounded-md border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
            @click="resetFilters"
          >
            Atur ulang filter
          </button>
        </div>
      </form>

      <!-- Table -->
      <DataTable
        :columns="columns"
        :rows="rows"
        :loading="loading"
        empty-text="Belum ada data penerima untuk filter ini."
      >
        <template #cell-program="{ row }">
          <span class="font-medium text-slate-800">{{ row.program }}</span>
          <span class="ml-1 text-xs text-slate-500">· {{ jenisBansosLabel[row.jenis] ?? row.jenis }}</span>
        </template>
        <template #cell-status="{ value }">
          <StatusBadge :status="value" kind="disbursement" />
        </template>
        <template #empty>
          <div class="space-y-1">
            <p class="font-medium text-slate-600">Belum ada data penerima untuk filter ini.</p>
            <p class="text-sm text-slate-400">Coba ubah atau atur ulang filter di atas.</p>
          </div>
        </template>
      </DataTable>

      <div v-if="!loading && rows.length > 0" class="mt-2">
        <Pagination :meta="meta" @change="onPageChange" />
      </div>
    </section>
  </PublicLayout>
</template>
