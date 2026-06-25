<script setup lang="ts">
import { ref, reactive, onMounted } from 'vue'
import { api } from '@/lib/api'
import { tanggal } from '@/lib/format'
import DataTable from '@/components/ui/DataTable.vue'
import Pagination from '@/components/ui/Pagination.vue'

interface AuditRow {
  id: number
  actor_sub: string
  actor_nik: string | null
  action: string
  entity: string
  entity_id: number | null
  before_json: unknown
  after_json: unknown
  ip: string | null
  created_at: string
}

interface AuditMeta {
  current_page: number
  last_page: number
  from: number | null
  to: number | null
  total: number
  per_page: number
}

const entityLabels: Record<string, string> = {
  household: 'Wilayah/KK',
  individual: 'Individu',
  bansos_program: 'Program Bansos',
  bansos_disbursement: 'Penyaluran Bansos',
  user: 'Pengguna',
  import_batch: 'Batch Impor',
}

const actionLabels: Record<string, string> = {
  create: 'Tambah',
  update: 'Ubah',
  delete: 'Hapus',
  login: 'Masuk',
  logout: 'Keluar',
  import: 'Impor',
  commit: 'Commit',
}

function entityLabel(value: string): string {
  return entityLabels[value] ?? value
}

function actionLabel(value: string): string {
  return actionLabels[value] ?? value
}

function actionBadgeClass(value: string): string {
  switch (value) {
    case 'create':
      return 'bg-green-50 text-green-700 ring-green-600/20'
    case 'update':
      return 'bg-amber-50 text-amber-700 ring-amber-600/20'
    case 'delete':
      return 'bg-red-50 text-red-700 ring-red-600/20'
    default:
      return 'bg-slate-100 text-slate-600 ring-slate-500/20'
  }
}

function waktu(value: string): string {
  const d = new Date(value)
  const jam = d.toLocaleTimeString('id-ID', {
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  })
  return `${tanggal(value)} ${jam}`
}

function prettyJson(value: unknown): string {
  if (value === null || value === undefined) return '—'
  try {
    return JSON.stringify(value, null, 2)
  } catch {
    return String(value)
  }
}

const columns = [
  { key: 'created_at', label: 'Waktu' },
  { key: 'actor_sub', label: 'Aktor' },
  { key: 'action', label: 'Aksi' },
  { key: 'entity', label: 'Entitas' },
  { key: 'entity_id', label: 'ID Entitas' },
]

const rows = ref<AuditRow[]>([])
const meta = ref<AuditMeta>({
  current_page: 1,
  last_page: 1,
  from: null,
  to: null,
  total: 0,
  per_page: 15,
})
const loading = ref(false)
const expandedId = ref<number | null>(null)

const filters = reactive<{ entity: string; action: string; actor_sub: string }>({
  entity: '',
  action: '',
  actor_sub: '',
})

async function fetchAudit(page = 1) {
  loading.value = true
  const params: Record<string, string | number> = { page }
  if (filters.entity) params.entity = filters.entity
  if (filters.action) params.action = filters.action
  if (filters.actor_sub) params.actor_sub = filters.actor_sub
  try {
    const res = await api.get('/staff/audit', { params })
    rows.value = res.data.data
    meta.value = res.data.meta
    expandedId.value = null
  } finally {
    loading.value = false
  }
}

function applyFilters() {
  fetchAudit(1)
}

function resetFilters() {
  filters.entity = ''
  filters.action = ''
  filters.actor_sub = ''
  fetchAudit(1)
}

function onPageChange(page: number) {
  fetchAudit(page)
}

function toggleExpand(id: number) {
  expandedId.value = expandedId.value === id ? null : id
}

onMounted(() => fetchAudit(1))
</script>

<template>
  <div class="space-y-6">
    <header class="flex flex-col gap-1">
      <h1 class="text-2xl font-semibold text-slate-800">Log Audit</h1>
      <p class="text-sm text-slate-500">
        Riwayat perubahan data oleh pengguna. Diurutkan dari yang terbaru.
      </p>
    </header>

    <section class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
      <form
        data-test="filter-form"
        class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4"
        @submit.prevent="applyFilters"
      >
        <div class="flex flex-col gap-1">
          <label for="filter-entity" class="text-xs font-medium text-slate-600">Entitas</label>
          <select
            id="filter-entity"
            v-model="filters.entity"
            data-test="filter-entity"
            class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
          >
            <option value="">Semua entitas</option>
            <option value="household">Wilayah/KK</option>
            <option value="individual">Individu</option>
            <option value="bansos_program">Program Bansos</option>
            <option value="bansos_disbursement">Penyaluran Bansos</option>
            <option value="user">Pengguna</option>
            <option value="import_batch">Batch Impor</option>
          </select>
        </div>

        <div class="flex flex-col gap-1">
          <label for="filter-action" class="text-xs font-medium text-slate-600">Aksi</label>
          <select
            id="filter-action"
            v-model="filters.action"
            data-test="filter-action"
            class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
          >
            <option value="">Semua aksi</option>
            <option value="create">Tambah</option>
            <option value="update">Ubah</option>
            <option value="delete">Hapus</option>
            <option value="import">Impor</option>
            <option value="commit">Commit</option>
          </select>
        </div>

        <div class="flex flex-col gap-1">
          <label for="filter-actor" class="text-xs font-medium text-slate-600">Aktor (sub)</label>
          <input
            id="filter-actor"
            v-model.trim="filters.actor_sub"
            data-test="filter-actor"
            type="text"
            placeholder="mis. sub pengguna"
            class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
          />
        </div>

        <div class="flex items-end gap-2">
          <button
            type="submit"
            class="inline-flex items-center justify-center rounded-md bg-teal-700 px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600/40"
          >
            Terapkan
          </button>
          <button
            type="button"
            class="inline-flex items-center justify-center rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
            @click="resetFilters"
          >
            Reset
          </button>
        </div>
      </form>
    </section>

    <section class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
      <DataTable
        :columns="columns"
        :rows="rows"
        :loading="loading"
        empty-text="Belum ada catatan audit."
      >
        <template #cell-created_at="{ row }">
          <span class="text-sm tabular-nums text-slate-700">
            {{ waktu(row.created_at) }}
          </span>
        </template>

        <template #cell-actor_sub="{ row }">
          <div class="flex flex-col">
            <span class="text-sm font-medium text-slate-800">
              {{ row.actor_sub }}
            </span>
            <span v-if="row.actor_nik" class="text-xs text-slate-400">
              NIK {{ row.actor_nik }}
            </span>
          </div>
        </template>

        <template #cell-action="{ row }">
          <span
            class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset"
            :class="actionBadgeClass(row.action)"
          >
            {{ actionLabel(row.action) }}
          </span>
        </template>

        <template #cell-entity="{ row }">
          <span class="text-sm text-slate-700">
            {{ entityLabel(row.entity) }}
          </span>
        </template>

        <template #cell-entity_id="{ row }">
          <span class="text-sm tabular-nums text-slate-600">
            {{ row.entity_id ?? '—' }}
          </span>
        </template>

        <template #actions="{ row }">
          <div>
            <button
              type="button"
              :data-test="`expand-${row.id}`"
              class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-sm font-medium text-teal-700 transition hover:bg-teal-50 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
              :aria-expanded="expandedId === row.id"
              @click="toggleExpand(row.id)"
            >
              {{ expandedId === row.id ? 'Tutup' : 'Lihat' }}
            </button>

            <div
              v-if="expandedId === row.id"
              :data-test="`detail-${row.id}`"
              class="mt-3 grid grid-cols-1 gap-4 rounded-md border border-slate-200 bg-slate-50 p-4 text-left md:grid-cols-2"
            >
              <div>
                <h3 class="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-500">
                  Sebelum
                </h3>
                <pre
                  class="max-h-64 overflow-auto rounded bg-white p-3 text-xs leading-relaxed text-slate-700 ring-1 ring-slate-200"
                >{{ prettyJson(row.before_json) }}</pre>
              </div>
              <div>
                <h3 class="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-500">
                  Sesudah
                </h3>
                <pre
                  class="max-h-64 overflow-auto rounded bg-white p-3 text-xs leading-relaxed text-slate-700 ring-1 ring-slate-200"
                >{{ prettyJson(row.after_json) }}</pre>
              </div>
              <p v-if="row.ip" class="text-xs text-slate-400 md:col-span-2">
                Alamat IP: <span class="tabular-nums">{{ row.ip }}</span>
              </p>
            </div>
          </div>
        </template>
      </DataTable>

      <div class="border-t border-slate-200 px-4 py-3">
        <Pagination :meta="meta" @change="onPageChange" />
      </div>
    </section>
  </div>
</template>
