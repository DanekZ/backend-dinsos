<script setup lang="ts">
import { tanggal } from '~/utils/format'

definePageMeta({ layout: 'default' })
useSeoMeta({ title: 'Impor Data — DinSos Bontang' })

const { $api } = useNuxtApp()
const router = useRouter()
const toast = useToast()

interface ImportBatch {
  id: number; jenis: string; status: string; total_rows: number | null
  ok_rows: number | null; error_rows: number | null; created_at: string
}

const batches = ref<ImportBatch[]>([])
const loading = ref(false)

const jenisLabel: Record<string, string> = { bansos: 'Bansos', desil: 'Desil', difabel: 'Difabel' }

const columns = [
  { key: 'id', label: 'ID' }, { key: 'jenis', label: 'Jenis' }, { key: 'status', label: 'Status' },
  { key: 'total_rows', label: 'Total Baris' }, { key: 'ok_rows', label: 'Valid' }, { key: 'error_rows', label: 'Error' }, { key: 'created_at', label: 'Dibuat' },
]

async function load() {
  loading.value = true
  try { const { data } = await $api.get('/staff/imports', { params: { per_page: 25 } }); batches.value = data.data }
  catch { toast.error('Gagal memuat data impor.') }
  finally { loading.value = false }
}

onMounted(load)
</script>

<template>
  <div class="space-y-6">
    <header class="flex items-center justify-between">
      <div>
        <h1 class="text-2xl font-semibold text-slate-800">Impor Data</h1>
        <p class="mt-1 text-sm text-slate-500">Riwayat dan status proses impor berkas.</p>
      </div>
      <UiRoleGate :roles="['admin', 'operator']">
        <UiAppButton variant="primary" data-test="new-import" @click="router.push('/import/wizard')">Impor Baru</UiAppButton>
      </UiRoleGate>
    </header>

    <div class="rounded-lg border border-slate-200 bg-white shadow-sm">
      <UiDataTable :columns="columns" :rows="batches" :loading="loading">
        <template #cell-jenis="{ row }">{{ jenisLabel[row.jenis] ?? row.jenis }}</template>
        <template #cell-status="{ row }"><UiStatusBadge :status="row.status" kind="import" /></template>
        <template #cell-created_at="{ row }">{{ tanggal(row.created_at) }}</template>
      </UiDataTable>
      <div v-if="!loading && batches.length === 0" class="px-6 py-12 text-center text-sm text-slate-500">
        Belum ada riwayat impor. Mulai dengan menekan tombol "Impor Baru".
      </div>
    </div>
  </div>
</template>
