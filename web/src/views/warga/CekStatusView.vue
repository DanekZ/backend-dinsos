<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { api } from '@/lib/api'
import { rupiah, statusLabelOf, tanggal } from '@/lib/format'

interface Disbursement {
  id: number
  program_id: number
  periode: string
  nominal: number
  status: string
  tanggal_salur?: string | null
}

interface StatusData {
  profil: { nama: string; nik?: string }
  desil: number | null
  difabel: boolean
  disbursements: Disbursement[]
}

const loading = ref(true)
const error = ref<string | null>(null)
const unlinked = ref(false)
const data = ref<StatusData | null>(null)

const bantuan = computed(() => data.value?.disbursements ?? [])

function messageFrom(err: unknown): string {
  return (err as { response?: { data?: { message?: string } } }).response?.data?.message
    ?? 'Gagal memuat status bansos.'
}

async function load(): Promise<void> {
  loading.value = true
  error.value = null
  try {
    const res = await api.get<{ data: StatusData }>('/penerima/cek-status')
    data.value = res.data.data
  } catch (err) {
    unlinked.value = (err as { response?: { status?: number } }).response?.status === 409
    error.value = messageFrom(err)
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <section class="space-y-5">
    <header>
      <h1 class="text-xl font-semibold text-slate-900">Cek Status Bansos</h1>
      <p class="mt-1 text-sm text-slate-600">Riwayat penyaluran untuk data Anda sendiri.</p>
    </header>

    <div v-if="loading" class="rounded-lg border border-slate-200 bg-white p-6 text-sm text-slate-600">
      Memuat status...
    </div>

    <div v-else-if="error" class="rounded-lg border border-red-200 bg-red-50 p-5 text-sm text-red-700">
      <p>{{ error }}</p>
      <RouterLink
        v-if="unlinked"
        class="mt-3 inline-flex rounded-lg bg-red-700 px-3 py-2 font-semibold text-white"
        to="/warga/tautkan"
      >
        Tautkan data
      </RouterLink>
    </div>

    <div v-else-if="data" class="space-y-5">
      <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
        <p class="text-sm text-slate-500">Nama</p>
        <p class="mt-1 text-lg font-semibold text-slate-900">{{ data.profil.nama }}</p>
        <div class="mt-4 grid gap-3 sm:grid-cols-2">
          <p class="rounded-lg bg-slate-50 p-3 text-sm text-slate-700">
            Desil {{ data.desil ?? '-' }}
          </p>
          <p class="rounded-lg bg-slate-50 p-3 text-sm text-slate-700">
            {{ data.difabel ? 'Difabel' : 'Non-difabel' }}
          </p>
        </div>
      </div>

      <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="font-semibold text-slate-900">Riwayat Penyaluran</h2>
        <p v-if="bantuan.length === 0" class="mt-3 text-sm text-slate-500">
          Belum ada riwayat penyaluran.
        </p>
        <ul v-else class="mt-3 divide-y divide-slate-100">
          <li v-for="item in bantuan" :key="item.id" class="py-3">
            <div class="flex items-start justify-between gap-4">
              <div>
                <p class="font-medium text-slate-800">Program #{{ item.program_id }}</p>
                <p class="text-sm text-slate-500">
                  {{ item.periode }} · {{ tanggal(item.tanggal_salur) }}
                </p>
              </div>
              <div class="text-right">
                <p class="font-semibold text-slate-900">{{ rupiah(item.nominal) }}</p>
                <p class="text-sm text-slate-500">{{ statusLabelOf(item.status) }}</p>
              </div>
            </div>
          </li>
        </ul>
      </div>
    </div>
  </section>
</template>
