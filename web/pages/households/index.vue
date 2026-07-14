<script setup lang="ts">
definePageMeta({ layout: 'default' })
useSeoMeta({ title: 'Data Keluarga — DinSos Bontang' })

const { $api } = useNuxtApp()
const toast = useToast()
const { items, meta, loading, fetchList, remove } = useCrud('/staff/households')

const columns = [
  { key: 'no_kk', label: 'No. KK' },
  { key: 'kelurahan', label: 'Kelurahan', format: (_val: any, row: any) => row.kelurahan?.nama ?? '-' },
  { key: 'desil', label: 'Desil', align: 'right' as const },
  { key: 'alamat', label: 'Alamat' },
]

const kelurahanOptions = ref<{ id: number; nama: string }[]>([])
const desilOptions = Array.from({ length: 10 }, (_, i) => i + 1)
const filters = reactive<{ kelurahan_id: string; desil: string }>({ kelurahan_id: '', desil: '' })

function currentParams(page = meta.value?.current_page ?? 1) {
  const params: Record<string, string | number> = { page }
  if (filters.kelurahan_id) params.kelurahan_id = filters.kelurahan_id
  if (filters.desil) params.desil = filters.desil
  return params
}

async function loadKelurahan() {
  try {
    const res = await $api.get('/staff/kelurahan')
    kelurahanOptions.value = res.data.data ?? res.data
  } catch {
    kelurahanOptions.value = []
  }
}

watch(() => [filters.kelurahan_id, filters.desil], () => fetchList(currentParams(1)))
function onPageChange(page: number) { fetchList(currentParams(page)) }

async function onDelete(row: { id: number; no_kk: string }) {
  if (!window.confirm(`Hapus keluarga dengan No. KK ${row.no_kk}?`)) return
  try {
    await remove(row.id)
    toast.success('Data keluarga berhasil dihapus.')
    fetchList(currentParams())
  } catch {
    toast.error('Gagal menghapus data keluarga.')
  }
}

onMounted(() => { loadKelurahan(); fetchList(currentParams(1)) })
</script>

<template>
  <section>
    <header class="mb-6 flex items-center justify-between">
      <div>
        <h1 class="text-xl font-semibold text-slate-800">Data Keluarga</h1>
        <p class="mt-1 text-sm text-slate-500">Kelola data Kartu Keluarga penerima manfaat.</p>
      </div>
      <UiRoleGate :roles="['admin', 'operator']">
        <NuxtLink to="/households/baru">
          <UiAppButton data-test="tambah-btn" variant="primary">Tambah Keluarga</UiAppButton>
        </NuxtLink>
      </UiRoleGate>
    </header>

    <div class="mb-4 grid grid-cols-1 gap-4 rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-3">
      <label class="flex flex-col gap-1">
        <span class="text-xs font-medium text-slate-600">Kelurahan</span>
        <select v-model="filters.kelurahan_id" data-test="filter-kelurahan" class="rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30">
          <option value="">Semua Kelurahan</option>
          <option v-for="k in kelurahanOptions" :key="k.id" :value="String(k.id)">{{ k.nama }}</option>
        </select>
      </label>
      <label class="flex flex-col gap-1">
        <span class="text-xs font-medium text-slate-600">Desil</span>
        <select v-model="filters.desil" data-test="filter-desil" class="rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30">
          <option value="">Semua Desil</option>
          <option v-for="d in desilOptions" :key="d" :value="String(d)">Desil {{ d }}</option>
        </select>
      </label>
    </div>

    <div class="rounded-lg border border-slate-200 bg-white shadow-sm">
      <UiDataTable :columns="columns" :rows="items" :loading="loading">
        <template #actions="{ row }">
          <UiRoleGate :roles="['admin', 'operator']">
            <div class="flex justify-end gap-2">
              <NuxtLink :to="`/households/${row.id}/edit`">
                <UiAppButton variant="secondary" data-test="edit-btn">Ubah</UiAppButton>
              </NuxtLink>
              <UiAppButton variant="danger" data-test="hapus-btn" @click="onDelete(row)">Hapus</UiAppButton>
            </div>
          </UiRoleGate>
        </template>
      </UiDataTable>
      <div class="border-t border-slate-200 px-4 py-3">
        <UiPagination v-if="meta" :meta="meta" @change="onPageChange" />
      </div>
    </div>
  </section>
</template>
