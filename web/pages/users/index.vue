<script setup lang="ts">
import { roleLabel } from '~/utils/format'
import { useAuthStore } from '~/stores/auth'

definePageMeta({ layout: 'default' })
useSeoMeta({ title: 'Manajemen Pengguna — DinSos Bontang' })

const router = useRouter()
const auth = useAuthStore()
const toast = useToast()
const { items, meta, loading, fetchList, remove } = useCrud('/staff/users')

const columns = [
  { key: 'nama', label: 'Nama' },
  { key: 'email', label: 'Email' },
  { key: 'role', label: 'Peran', format: (val: string) => roleLabel(val) },
  { key: 'aktif', label: 'Status', format: (val: boolean) => (val ? 'Aktif' : 'Nonaktif') },
  { key: 'is_break_glass', label: 'Break Glass', format: (val: boolean) => (val ? 'Ya' : '—') },
]

function load(page = 1) { fetchList({ page }) }
function isSelf(row: any): boolean { return auth.user?.id === row.id }

async function onDelete(row: any) {
  if (isSelf(row)) return
  if (!window.confirm(`Hapus pengguna "${row.nama}"? Tindakan ini tidak dapat dibatalkan.`)) return
  try { await remove(row.id); toast.success('Pengguna berhasil dihapus.'); load((meta as any).value?.current_page ?? 1) }
  catch (e: any) { toast.error(e?.response?.data?.message ?? 'Gagal menghapus pengguna.') }
}

onMounted(() => load())
</script>

<template>
  <div>
    <div class="flex items-center justify-between mb-6">
      <div>
        <h1 class="text-xl font-semibold text-slate-800">Manajemen Pengguna</h1>
        <p class="text-sm text-slate-500">Kelola akun staf Dinas Sosial dan peran aksesnya.</p>
      </div>
      <UiRoleGate :roles="['admin']">
        <UiAppButton variant="primary" type="button" @click="router.push('/users/baru')">Tambah Pengguna</UiAppButton>
      </UiRoleGate>
    </div>

    <div class="bg-white border border-slate-200 rounded-lg shadow-sm">
      <UiDataTable :columns="columns" :rows="items" :loading="loading">
        <template #actions="{ row }">
          <UiRoleGate :roles="['admin']">
            <div class="flex items-center justify-end gap-2">
              <button type="button" class="text-sm font-medium text-teal-700 hover:text-teal-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 rounded px-1" :data-test="`edit-${row.id}`" @click="router.push(`/users/${row.id}/edit`)">Ubah</button>
              <button type="button" class="text-sm font-medium rounded px-1 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600" :class="isSelf(row) ? 'text-slate-300 cursor-not-allowed' : 'text-red-600 hover:text-red-700'" :disabled="isSelf(row)" :title="isSelf(row) ? 'Anda tidak dapat menghapus akun sendiri' : 'Hapus pengguna'" :data-test="`delete-${row.id}`" @click="onDelete(row)">Hapus</button>
            </div>
          </UiRoleGate>
        </template>
      </UiDataTable>
      <div class="border-t border-slate-200 px-4 py-3">
        <UiPagination :meta="(meta as any)" @change="load" />
      </div>
    </div>
  </div>
</template>
