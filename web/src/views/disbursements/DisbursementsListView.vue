<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useCrud } from '@/composables/useCrud'
import { api } from '@/lib/api'
import { rupiah, tanggal, statusLabel } from '@/lib/format'
import Pagination from '@/components/ui/Pagination.vue'
import StatusBadge from '@/components/ui/StatusBadge.vue'
import AppButton from '@/components/ui/AppButton.vue'
import RoleGate from '@/components/ui/RoleGate.vue'

interface ProgramOption {
  id: number
  nama: string
}

const router = useRouter()
const crud = useCrud('/staff/bansos-disbursements')

const programs = ref<ProgramOption[]>([])
const filterProgram = ref('')
const filterStatus = ref('')
const filterPeriode = ref('')
const page = ref(1)

// Handle both real Vue refs (production) and plain-object mocks (tests)
const rows = computed<any[]>(() => {
  const v = crud.items
  return Array.isArray(v) ? v : (v as any)?.value ?? []
})
const isLoading = computed<boolean>(() => {
  const v = crud.loading
  if (typeof v === 'boolean') return v
  return Boolean((v as any)?.value)
})
const pageMeta = computed(() => {
  const v = crud.meta
  if (v === null || v === undefined) return null
  if ('current_page' in (v as any)) return v as any
  return (v as any)?.value ?? null
})

const statusOptions = [
  { value: 'disalurkan', label: statusLabel['disalurkan'] },
  { value: 'pending', label: statusLabel['pending'] },
  { value: 'gagal', label: statusLabel['gagal'] },
  { value: 'dibatalkan', label: statusLabel['dibatalkan'] },
]

function buildParams() {
  const params: Record<string, string | number> = { page: page.value }
  if (filterProgram.value) params.program_id = filterProgram.value
  if (filterStatus.value) params.status = filterStatus.value
  if (filterPeriode.value) params.periode = filterPeriode.value
  return params
}

async function load() {
  await crud.fetchList(buildParams())
}

async function loadPrograms() {
  try {
    const res = await api.get('/staff/bansos-programs', { params: { per_page: 100 } })
    programs.value = res.data.data
  } catch {
    programs.value = []
  }
}

watch([filterProgram, filterStatus, filterPeriode], () => {
  page.value = 1
  load()
})

function goToPage(p: number) {
  page.value = p
  load()
}

onMounted(() => {
  loadPrograms()
  load()
})
</script>

<template>
  <div>
    <div class="mb-6 flex items-center justify-between gap-4">
      <div>
        <h1 class="text-xl font-semibold text-slate-800">Penyaluran Bansos</h1>
        <p class="mt-1 text-sm text-slate-500">
          Kelola data penyaluran bantuan sosial kepada penerima manfaat.
        </p>
      </div>
      <RoleGate :roles="['admin', 'operator']">
        <AppButton
          variant="primary"
          data-test="tambah"
          @click="router.push({ name: 'disbursements.create' })"
        >
          Tambah Penyaluran
        </AppButton>
      </RoleGate>
    </div>

    <!-- Filters -->
    <div
      class="mb-4 grid gap-3 rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-3"
    >
      <label class="flex flex-col gap-1 text-sm">
        <span class="font-medium text-slate-600">Program</span>
        <select
          v-model="filterProgram"
          data-test="filter-program"
          class="rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
        >
          <option value="">Semua program</option>
          <option v-for="p in programs" :key="p.id" :value="String(p.id)">{{ p.nama }}</option>
        </select>
      </label>
      <label class="flex flex-col gap-1 text-sm">
        <span class="font-medium text-slate-600">Status</span>
        <select
          v-model="filterStatus"
          data-test="filter-status"
          class="rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
        >
          <option value="">Semua status</option>
          <option v-for="s in statusOptions" :key="s.value" :value="s.value">{{ s.label }}</option>
        </select>
      </label>
      <label class="flex flex-col gap-1 text-sm">
        <span class="font-medium text-slate-600">Periode (YYYY-MM)</span>
        <input
          v-model="filterPeriode"
          data-test="filter-periode"
          type="month"
          class="rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
        />
      </label>
    </div>

    <!-- Table -->
    <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white shadow-sm">
      <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50">
          <tr>
            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Program</th>
            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Periode</th>
            <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Nominal</th>
            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Status</th>
            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Tanggal Salur</th>
            <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-if="isLoading" data-test="table-loading">
            <td colspan="6" class="px-4 py-10 text-center text-slate-500">Memuat data…</td>
          </tr>
          <tr v-else-if="rows.length === 0">
            <td colspan="6" class="px-4 py-12 text-center text-slate-500">
              Belum ada data penyaluran bansos.
            </td>
          </tr>
          <tr
            v-else
            v-for="row in rows"
            :key="row.id"
            class="transition-colors hover:bg-slate-50"
          >
            <td class="px-4 py-3 text-slate-700">{{ row.program?.nama ?? '-' }}</td>
            <td class="px-4 py-3 tabular-nums text-slate-700">{{ row.periode }}</td>
            <td class="px-4 py-3 text-right tabular-nums text-slate-800">
              {{ rupiah(row.nominal) }}
            </td>
            <td class="px-4 py-3">
              <StatusBadge :status="row.status" data-test="status-badge" />
            </td>
            <td class="px-4 py-3 tabular-nums text-slate-700">
              {{ row.tanggal_salur ? tanggal(row.tanggal_salur) : '-' }}
            </td>
            <td class="px-4 py-3 text-right">
              <RoleGate :roles="['admin', 'operator']">
                <button
                  type="button"
                  class="rounded-md px-2 py-1 text-sm font-medium text-teal-700 hover:bg-teal-50 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
                  @click="router.push({ name: 'disbursements.edit', params: { id: row.id } })"
                >
                  Ubah
                </button>
              </RoleGate>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <Pagination v-if="pageMeta" :meta="pageMeta" class="mt-4" @change="goToPage" />
  </div>
</template>
