<script setup lang="ts">
import { tanggal, jenisBansosLabel, sumberDanaLabel } from '~/utils/format'

definePageMeta({ layout: 'default' })
useSeoMeta({ title: 'Program Bansos — DinSos Bontang' })

interface Program { id: number; nama: string; jenis: string; sumber_dana: string; periode_mulai: string; aktif: boolean }

const router = useRouter()
const { items, meta, loading, fetchList } = useCrud('/staff/bansos-programs')

const columns = [
  { key: 'nama', label: 'Nama Program' },
  { key: 'jenis', label: 'Jenis', format: (val: string) => jenisBansosLabel[val] ?? val },
  { key: 'sumber_dana', label: 'Sumber Dana', format: (val: string) => sumberDanaLabel[val] ?? val },
  { key: 'periode_mulai', label: 'Periode Mulai', format: (val: string) => tanggal(val) },
  { key: 'aktif', label: 'Status', format: (val: boolean) => (val ? 'Aktif' : 'Nonaktif') },
]

function load(page = 1) { fetchList({ page }) }
onMounted(() => load())
</script>

<template>
  <div>
    <header class="flex items-center justify-between mb-6">
      <div>
        <h1 class="text-xl font-semibold text-slate-800">Program Bansos</h1>
        <p class="text-sm text-slate-500">Kelola daftar program bantuan sosial.</p>
      </div>
      <UiRoleGate :roles="['admin', 'operator']">
        <UiAppButton variant="primary" @click="router.push('/programs/baru')">Tambah Program</UiAppButton>
      </UiRoleGate>
    </header>

    <div class="rounded-lg border border-slate-200 bg-white shadow-sm">
      <UiDataTable :columns="columns" :rows="(items as Program[])" :loading="loading">
        <template #actions="{ row }">
          <UiRoleGate :roles="['admin', 'operator']">
            <UiAppButton variant="secondary" @click="router.push(`/programs/${row.id}/edit`)">Ubah</UiAppButton>
          </UiRoleGate>
        </template>
      </UiDataTable>
      <div v-if="meta" class="border-t border-slate-200 px-4 py-3">
        <UiPagination :meta="meta" @change="load" />
      </div>
    </div>
  </div>
</template>
