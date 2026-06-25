<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '@/lib/api'
import { useToast } from '@/composables/useToast'
import AppButton from '@/components/ui/AppButton.vue'
import DataTable from '@/components/ui/DataTable.vue'
import StatusBadge from '@/components/ui/StatusBadge.vue'
import RoleGate from '@/components/ui/RoleGate.vue'
import { tanggal } from '@/lib/format'

interface ImportBatch {
  id: number
  jenis: string
  status: string
  total_rows: number | null
  ok_rows: number | null
  error_rows: number | null
  created_at: string
}

const router = useRouter()
const toast = useToast()
const batches = ref<ImportBatch[]>([])
const loading = ref(false)

const jenisLabel: Record<string, string> = {
  bansos: 'Bansos',
  desil: 'Desil',
  difabel: 'Difabel',
}

const columns = [
  { key: 'id', label: 'ID' },
  { key: 'jenis', label: 'Jenis' },
  { key: 'status', label: 'Status' },
  { key: 'total_rows', label: 'Total Baris' },
  { key: 'ok_rows', label: 'Valid' },
  { key: 'error_rows', label: 'Error' },
  { key: 'created_at', label: 'Dibuat' },
]

async function load() {
  loading.value = true
  try {
    const { data } = await api.get('/staff/imports', { params: { per_page: 25 } })
    batches.value = data.data
  } catch {
    toast.error('Gagal memuat data impor.')
  } finally {
    loading.value = false
  }
}

function openWizard() {
  router.push({ name: 'import-wizard' })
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
      <RoleGate :roles="['admin', 'operator']">
        <AppButton variant="primary" data-test="new-import" @click="openWizard">
          Impor Baru
        </AppButton>
      </RoleGate>
    </header>

    <div class="rounded-lg border border-slate-200 bg-white shadow-sm">
      <DataTable :columns="columns" :rows="batches" :loading="loading">
        <template #cell-jenis="{ row }">
          {{ jenisLabel[row.jenis] ?? row.jenis }}
        </template>
        <template #cell-status="{ row }">
          <StatusBadge :status="row.status" />
        </template>
        <template #cell-created_at="{ row }">
          {{ tanggal(row.created_at) }}
        </template>
      </DataTable>

      <div
        v-if="!loading && batches.length === 0"
        class="px-6 py-12 text-center text-sm text-slate-500"
      >
        Belum ada riwayat impor. Mulai dengan menekan tombol "Impor Baru".
      </div>
    </div>
  </div>
</template>
