<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useCrud } from '@/composables/useCrud'
import { api } from '@/lib/api'
import { rupiah, tanggal, statusLabel } from '@/lib/format'
import Pagination from '@/components/ui/Pagination.vue'
import StatusBadge from '@/components/ui/StatusBadge.vue'
import DataTable from '@/components/ui/DataTable.vue'
import AppButton from '@/components/ui/AppButton.vue'
import RoleGate from '@/components/ui/RoleGate.vue'

interface ProgramOption {
  id: number
  nama: string
}

const router = useRouter()
const { items, meta, loading, fetchList } = useCrud('/staff/bansos-disbursements')

const programs = ref<ProgramOption[]>([])
const filterProgram = ref('')
const filterStatus = ref('')
const filterPeriode = ref('')
const page = ref(1)

const columns = [
  { key: 'program', label: 'Program' },
  { key: 'periode', label: 'Periode' },
  { key: 'nominal', label: 'Nominal', align: 'right' as const },
  { key: 'status', label: 'Status' },
  { key: 'tanggal_salur', label: 'Tanggal Salur' },
]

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
  await fetchList(buildParams())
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
    <DataTable :columns="columns" :rows="items" :loading="loading">
      <template #cell-program="{ row }">
        {{ row.program?.nama ?? '-' }}
      </template>
      <template #cell-nominal="{ row }">
        {{ rupiah(row.nominal) }}
      </template>
      <template #cell-status="{ row }">
        <StatusBadge :status="row.status" data-test="status-badge" />
      </template>
      <template #cell-tanggal_salur="{ row }">
        {{ row.tanggal_salur ? tanggal(row.tanggal_salur) : '-' }}
      </template>
      <template #actions="{ row }">
        <RoleGate :roles="['admin', 'operator']">
          <button
            type="button"
            class="rounded-md px-2 py-1 text-sm font-medium text-teal-700 hover:bg-teal-50 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
            @click="router.push({ name: 'disbursements.edit', params: { id: row.id } })"
          >
            Ubah
          </button>
        </RoleGate>
      </template>
    </DataTable>

    <Pagination v-if="meta" :meta="meta" class="mt-4" @change="goToPage" />
  </div>
</template>
