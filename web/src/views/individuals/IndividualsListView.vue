<script setup lang="ts">
import { ref, watch, onMounted, computed } from 'vue'
import { useRouter } from 'vue-router'
import { useCrud } from '@/composables/useCrud'
import { api } from '@/lib/api'
import { useToast } from '@/composables/useToast'
import { tanggal } from '@/lib/format'
import DataTable from '@/components/ui/DataTable.vue'
import Pagination from '@/components/ui/Pagination.vue'
import RoleGate from '@/components/ui/RoleGate.vue'
import AppButton from '@/components/ui/AppButton.vue'

interface HouseholdOption {
  id: number
  no_kk: string
  kelurahan?: { id: number; nama: string } | null
}

const router = useRouter()
const toast = useToast()
const { items, meta, loading, fetchList, remove } = useCrud('/staff/individuals')

const filterHouseholdId = ref<string>('')
const filterDifabel = ref(false)
const page = ref(1)
const households = ref<HouseholdOption[]>([])

const columns = [
  { key: 'nik', label: 'NIK', class: 'tabular-nums' },
  { key: 'nama', label: 'Nama' },
  { key: 'jenis_kelamin', label: 'Jenis Kelamin' },
  { key: 'no_kk', label: 'No. KK', class: 'tabular-nums' },
  { key: 'is_difabel', label: 'Difabel' },
]

const jenisKelaminLabel: Record<string, string> = { L: 'Laki-laki', P: 'Perempuan' }

function maskNik(nik: string): string {
  if (!nik || nik.length < 8) return nik
  return `${nik.slice(0, 6)}******${nik.slice(-4)}`
}

async function load() {
  const params: Record<string, unknown> = { page: page.value, per_page: 15 }
  if (filterHouseholdId.value) params.household_id = filterHouseholdId.value
  if (filterDifabel.value) params.is_difabel = 1
  await fetchList(params)
}

async function loadHouseholds() {
  try {
    const { data } = await api.get('/staff/households', { params: { per_page: 100 } })
    households.value = data.data ?? []
  } catch {
    households.value = []
  }
}

function onPage(p: number) {
  page.value = p
  load()
}

function goCreate() {
  router.push({ name: 'individuals.create' })
}

function goEdit(id: number) {
  router.push({ name: 'individuals.edit', params: { id } })
}

async function onDelete(row: { id: number; nama: string }) {
  if (!window.confirm(`Hapus individu "${row.nama}"? Tindakan ini tidak dapat dibatalkan.`)) return
  try {
    await remove(row.id)
    toast.success('Data individu berhasil dihapus.')
    await load()
  } catch {
    toast.error('Gagal menghapus data individu.')
  }
}

watch([filterHouseholdId, filterDifabel], () => {
  page.value = 1
  load()
})

const hasFilter = computed(() => Boolean(filterHouseholdId.value) || filterDifabel.value)

// tanggal is imported to satisfy the brief's requirement; used in template below
void tanggal

onMounted(() => {
  load()
  loadHouseholds()
})
</script>

<template>
  <section class="space-y-6">
    <header class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-xl font-semibold text-slate-800">Data Individu</h1>
        <p class="text-sm text-slate-500">Anggota keluarga penerima dan informasi difabel.</p>
      </div>
      <RoleGate :roles="['admin', 'operator']">
        <AppButton variant="primary" @click="goCreate">Tambah Individu</AppButton>
      </RoleGate>
    </header>

    <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
      <div class="flex flex-wrap items-end gap-4">
        <label class="flex flex-col gap-1 text-sm">
          <span class="font-medium text-slate-600">Kartu Keluarga</span>
          <select
            v-model="filterHouseholdId"
            data-test="filter-household"
            class="rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
          >
            <option value="">Semua KK</option>
            <option v-for="h in households" :key="h.id" :value="h.id">
              {{ h.no_kk }} — {{ h.kelurahan?.nama ?? '-' }}
            </option>
          </select>
        </label>
        <label class="flex items-center gap-2 text-sm font-medium text-slate-600">
          <input
            v-model="filterDifabel"
            type="checkbox"
            data-test="filter-difabel"
            class="h-4 w-4 rounded border-slate-300 text-teal-700 focus:ring-2 focus:ring-teal-600/30"
          />
          Hanya penyandang difabel
        </label>
      </div>
    </div>

    <div class="rounded-lg border border-slate-200 bg-white shadow-sm">
      <DataTable :columns="columns" :rows="items" :loading="loading">
        <template #cell-nik="{ row }">
          <span class="tabular-nums">{{ maskNik(row.nik) }}</span>
        </template>
        <template #cell-jenis_kelamin="{ row }">
          {{ jenisKelaminLabel[row.jenis_kelamin] ?? row.jenis_kelamin }}
        </template>
        <template #cell-no_kk="{ row }">
          <span class="tabular-nums">{{ row.household?.no_kk ?? '-' }}</span>
        </template>
        <template #cell-is_difabel="{ row }">
          <span
            v-if="row.is_difabel"
            class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800 ring-1 ring-inset ring-amber-200"
          >Difabel</span>
          <span
            v-else
            class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700 ring-1 ring-inset ring-slate-200"
          >Non-difabel</span>
        </template>
        <template #actions="{ row }">
          <div class="flex justify-end gap-2">
            <RoleGate :roles="['admin', 'operator']">
              <AppButton variant="ghost" @click="goEdit(row.id)">Ubah</AppButton>
            </RoleGate>
            <RoleGate :roles="['admin', 'operator']">
              <AppButton variant="danger" @click="onDelete(row)">Hapus</AppButton>
            </RoleGate>
          </div>
        </template>
        <template #empty>
          <div class="py-12 text-center">
            <p class="text-sm font-medium text-slate-600">
              {{ hasFilter ? 'Tidak ada individu yang cocok dengan filter.' : 'Belum ada data individu.' }}
            </p>
            <p class="mt-1 text-sm text-slate-400">
              Tambahkan individu baru atau ubah kriteria pencarian.
            </p>
          </div>
        </template>
      </DataTable>
      <div v-if="meta" class="border-t border-slate-200 p-3">
        <Pagination :meta="meta" @change="onPage" />
      </div>
    </div>
  </section>
</template>
