<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useCrud } from '@/composables/useCrud'
import { useAuthStore } from '@/stores/auth'
import { useToast } from '@/composables/useToast'
import { roleLabel } from '@/lib/format'
import AppLayout from '@/layouts/AppLayout.vue'
import DataTable from '@/components/ui/DataTable.vue'
import Pagination from '@/components/ui/Pagination.vue'
import AppButton from '@/components/ui/AppButton.vue'
import RoleGate from '@/components/ui/RoleGate.vue'

interface UserRow {
  id: number
  nama: string
  email: string
  role: string
  is_break_glass: boolean
  aktif: boolean
  kelurahan_scope_id: number | null
}

const router = useRouter()
const auth = useAuthStore()
const toast = useToast()
const { items, meta, loading, fetchList, remove } = useCrud('/staff/users')

// Use computed to handle both real Vue refs (auto-unwrapped) and plain-object mocks
const rows = computed(() => (items as any).value ?? items)
const isLoading = computed(() => (loading as any).value ?? loading)
const currentMeta = computed(() => (meta as any).value ?? meta)

const columns = [
  { key: 'nama', label: 'Nama' },
  { key: 'email', label: 'Email' },
  {
    key: 'role',
    label: 'Peran',
    format: (val: string) => roleLabel(val),
  },
  {
    key: 'aktif',
    label: 'Status',
    format: (val: boolean) => (val ? 'Aktif' : 'Nonaktif'),
  },
  {
    key: 'is_break_glass',
    label: 'Break Glass',
    format: (val: boolean) => (val ? 'Ya' : '—'),
  },
]

function load(page = 1) {
  fetchList({ page })
}

function goCreate() {
  router.push('/users/baru')
}

function goEdit(id: number) {
  router.push(`/users/${id}/edit`)
}

function isSelf(row: UserRow): boolean {
  return auth.user?.id === row.id
}

async function onDelete(row: UserRow) {
  if (isSelf(row)) return
  if (!window.confirm(`Hapus pengguna "${row.nama}"? Tindakan ini tidak dapat dibatalkan.`)) return
  try {
    await remove(row.id)
    toast.success('Pengguna berhasil dihapus.')
    load(currentMeta.value?.current_page ?? 1)
  } catch (e: any) {
    const msg = e?.response?.data?.message ?? 'Gagal menghapus pengguna.'
    toast.error(msg)
  }
}

onMounted(() => load())
</script>

<template>
  <AppLayout>
    <div class="flex items-center justify-between mb-6">
      <div>
        <h1 class="text-xl font-semibold text-slate-800">Manajemen Pengguna</h1>
        <p class="text-sm text-slate-500">Kelola akun staf Dinas Sosial dan peran aksesnya.</p>
      </div>
      <RoleGate :roles="['admin']">
        <AppButton variant="primary" type="button" @click="goCreate">
          Tambah Pengguna
        </AppButton>
      </RoleGate>
    </div>

    <div class="bg-white border border-slate-200 rounded-lg shadow-sm">
      <DataTable :columns="columns" :rows="rows" :loading="isLoading">
        <template #actions="{ row }">
          <div class="flex items-center justify-end gap-2">
            <button
              type="button"
              class="text-sm font-medium text-teal-700 hover:text-teal-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 rounded px-1"
              :data-test="`edit-${row.id}`"
              @click="goEdit(row.id)"
            >
              Ubah
            </button>
            <button
              type="button"
              class="text-sm font-medium rounded px-1 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600"
              :class="
                isSelf(row)
                  ? 'text-slate-300 cursor-not-allowed'
                  : 'text-red-600 hover:text-red-700'
              "
              :disabled="isSelf(row)"
              :title="isSelf(row) ? 'Anda tidak dapat menghapus akun sendiri' : 'Hapus pengguna'"
              :data-test="`delete-${row.id}`"
              @click="onDelete(row)"
            >
              Hapus
            </button>
          </div>
        </template>
      </DataTable>

      <div class="border-t border-slate-200 px-4 py-3">
        <Pagination :meta="currentMeta" @change="load" />
      </div>
    </div>
  </AppLayout>
</template>
