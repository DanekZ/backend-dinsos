<script setup lang="ts">
import { onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useCrud } from '@/composables/useCrud'
import { tanggal, jenisBansosLabel, sumberDanaLabel } from '@/lib/format'
import DataTable from '@/components/ui/DataTable.vue'
import Pagination from '@/components/ui/Pagination.vue'
import AppButton from '@/components/ui/AppButton.vue'
import RoleGate from '@/components/ui/RoleGate.vue'

interface Program {
  id: number
  nama: string
  jenis: string
  sumber_dana: string
  periode_mulai: string
  aktif: boolean
}

const router = useRouter()
const { items, meta, loading, fetchList } = useCrud('/staff/bansos-programs')

const columns = [
  { key: 'nama', label: 'Nama Program' },
  {
    key: 'jenis',
    label: 'Jenis',
    format: (val: string) => jenisBansosLabel[val] ?? val,
  },
  {
    key: 'sumber_dana',
    label: 'Sumber Dana',
    format: (val: string) => sumberDanaLabel[val] ?? val,
  },
  {
    key: 'periode_mulai',
    label: 'Periode Mulai',
    format: (val: string) => tanggal(val),
  },
  {
    key: 'aktif',
    label: 'Status',
    format: (val: boolean) => (val ? 'Aktif' : 'Nonaktif'),
  },
]

function load(page = 1) {
  fetchList({ page })
}

onMounted(() => load())
</script>

<template>
  <div>
    <header class="flex items-center justify-between mb-6">
      <div>
        <h1 class="text-xl font-semibold text-slate-800">Program Bansos</h1>
        <p class="text-sm text-slate-500">Kelola daftar program bantuan sosial.</p>
      </div>
      <RoleGate :roles="['admin', 'operator']">
        <AppButton variant="primary" @click="router.push({ name: 'program-baru' })">
          Tambah Program
        </AppButton>
      </RoleGate>
    </header>

    <div class="rounded-lg border border-slate-200 bg-white shadow-sm">
      <DataTable :columns="columns" :rows="(items as Program[])" :loading="loading">
        <template #actions="{ row }">
          <RoleGate :roles="['admin', 'operator']">
            <AppButton
              variant="secondary"
              @click="router.push({ name: 'program-edit', params: { id: row.id } })"
            >
              Ubah
            </AppButton>
          </RoleGate>
        </template>
      </DataTable>
      <div v-if="meta" class="border-t border-slate-200 px-4 py-3">
        <Pagination :meta="meta" @change="load" />
      </div>
    </div>
  </div>
</template>
