<script setup lang="ts">
import { onMounted, ref, computed } from 'vue'
import { api } from '@/lib/api'
import { rupiah, disabilityJenisLabel } from '@/lib/format'

interface DashboardData {
  summary: Record<string, number>
  total_dana: number
  distribusi_desil: Record<string, number>
  difabel_per_jenis: Record<string, number>
  penerima_per_kelurahan: Record<string, number>
}

const loading = ref(true)
const error = ref<string | null>(null)
const data = ref<DashboardData | null>(null)

const numberFmt = new Intl.NumberFormat('id-ID')
function angka(n: number | null | undefined): string {
  return numberFmt.format(typeof n === 'number' && Number.isFinite(n) ? n : 0)
}

const totalPenerima = computed(() => data.value?.summary?.total_penerima ?? 0)
const totalKk = computed(() => data.value?.summary?.total_kk ?? 0)
const totalDifabel = computed(() => data.value?.summary?.total_difabel ?? 0)

// Desil selalu 1..10 berurutan agar grafik konsisten.
const desilBars = computed(() => {
  const src = data.value?.distribusi_desil ?? {}
  const rows = Array.from({ length: 10 }, (_, i) => {
    const key = String(i + 1)
    return { label: key, value: src[key] ?? 0 }
  })
  const max = Math.max(1, ...rows.map((r) => r.value))
  return rows.map((r) => ({ ...r, pct: Math.round((r.value / max) * 100) }))
})

const difabelBars = computed(() => {
  const src = data.value?.difabel_per_jenis ?? {}
  const rows = Object.entries(src).map(([jenis, value]) => ({
    label: disabilityJenisLabel(jenis),
    value,
  }))
  const max = Math.max(1, ...rows.map((r) => r.value))
  return rows.map((r) => ({ ...r, pct: Math.round((r.value / max) * 100) }))
})

const kelurahanBars = computed(() => {
  const src = data.value?.penerima_per_kelurahan ?? {}
  const rows = Object.entries(src)
    .map(([nama, value]) => ({ label: nama, value }))
    .sort((a, b) => b.value - a.value)
  const max = Math.max(1, ...rows.map((r) => r.value))
  return rows.map((r) => ({ ...r, pct: Math.round((r.value / max) * 100) }))
})

async function load() {
  loading.value = true
  error.value = null
  try {
    const res = await api.get('/staff/dashboard')
    data.value = res.data as DashboardData
  } catch {
    error.value = 'Gagal memuat data dashboard. Silakan coba lagi.'
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <section>
    <header class="mb-6">
      <h1 class="text-2xl font-semibold text-slate-800">Dashboard</h1>
      <p class="mt-1 text-sm text-slate-500">
        Ringkasan data penerima bantuan sosial Dinas Sosial Kota Bontang.
      </p>
    </header>

    <div
      v-if="loading"
      data-test="dashboard-loading"
      class="flex items-center gap-3 rounded-lg border border-slate-200 bg-white p-8 text-slate-500 shadow-sm"
    >
      <span
        class="h-5 w-5 animate-spin rounded-full border-2 border-slate-300 border-t-teal-700"
        aria-hidden="true"
      ></span>
      <span>Memuat data dashboard…</span>
    </div>

    <div
      v-else-if="error"
      data-test="dashboard-error"
      class="rounded-lg border border-red-200 bg-red-50 p-6 text-red-700"
    >
      <p>{{ error }}</p>
      <button
        type="button"
        class="mt-3 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-red-400"
        @click="load"
      >
        Coba lagi
      </button>
    </div>

    <div v-else-if="data" data-test="dashboard-content" class="space-y-6">
      <!-- Kartu ringkasan -->
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div
          data-test="stat-total-penerima"
          class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"
        >
          <p class="text-sm font-medium text-slate-500">Total Penerima</p>
          <p class="mt-2 text-3xl font-semibold tabular-nums text-slate-800">
            {{ angka(totalPenerima) }}
          </p>
        </div>

        <div
          data-test="stat-total-kk"
          class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"
        >
          <p class="text-sm font-medium text-slate-500">Total Keluarga (KK)</p>
          <p class="mt-2 text-3xl font-semibold tabular-nums text-slate-800">
            {{ angka(totalKk) }}
          </p>
        </div>

        <div
          data-test="stat-total-difabel"
          class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"
        >
          <p class="text-sm font-medium text-slate-500">Jumlah Difabel</p>
          <p class="mt-2 text-3xl font-semibold tabular-nums text-slate-800">
            {{ angka(totalDifabel) }}
          </p>
        </div>

        <div
          data-test="stat-total-dana"
          class="rounded-lg border border-teal-200 bg-teal-50 p-5 shadow-sm"
        >
          <p class="text-sm font-medium text-teal-700">Total Dana Tersalurkan</p>
          <p class="mt-2 text-2xl font-semibold tabular-nums text-teal-800">
            {{ rupiah(data.total_dana) }}
          </p>
        </div>
      </div>

      <!-- Panel grafik -->
      <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <!-- Distribusi Desil -->
        <div
          data-test="panel-desil"
          class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"
        >
          <h2 class="text-base font-semibold text-slate-800">Distribusi Desil</h2>
          <p class="mt-1 text-xs text-slate-500">Jumlah keluarga per peringkat desil (1–10).</p>
          <ul class="mt-4 space-y-2">
            <li
              v-for="bar in desilBars"
              :key="bar.label"
              data-test="bar-desil"
              class="flex items-center gap-3"
            >
              <span class="w-8 text-right text-sm font-medium tabular-nums text-slate-600">
                {{ bar.label }}
              </span>
              <span class="h-3 flex-1 overflow-hidden rounded-full bg-slate-100">
                <span
                  class="block h-full rounded-full bg-teal-600"
                  :style="{ width: bar.pct + '%' }"
                ></span>
              </span>
              <span class="w-12 text-right text-sm tabular-nums text-slate-700">
                {{ angka(bar.value) }}
              </span>
            </li>
          </ul>
        </div>

        <!-- Difabel per Jenis -->
        <div
          data-test="panel-difabel"
          class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"
        >
          <h2 class="text-base font-semibold text-slate-800">Difabel per Jenis</h2>
          <p class="mt-1 text-xs text-slate-500">Sebaran penyandang disabilitas menurut jenis.</p>

          <p
            v-if="difabelBars.length === 0"
            data-test="empty-difabel"
            class="mt-6 rounded-lg border border-dashed border-slate-200 bg-slate-50 p-6 text-center text-sm text-slate-500"
          >
            Belum ada data difabel.
          </p>

          <ul v-else class="mt-4 space-y-3">
            <li v-for="bar in difabelBars" :key="bar.label" data-test="bar-difabel">
              <div class="flex items-center justify-between text-sm">
                <span class="font-medium text-slate-700">{{ bar.label }}</span>
                <span class="tabular-nums text-slate-600">{{ angka(bar.value) }}</span>
              </div>
              <span class="mt-1 block h-3 overflow-hidden rounded-full bg-slate-100">
                <span
                  class="block h-full rounded-full bg-amber-500"
                  :style="{ width: bar.pct + '%' }"
                ></span>
              </span>
            </li>
          </ul>
        </div>

        <!-- Penerima per Kelurahan -->
        <div
          data-test="panel-kelurahan"
          class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm lg:col-span-2"
        >
          <h2 class="text-base font-semibold text-slate-800">Penerima per Kelurahan</h2>
          <p class="mt-1 text-xs text-slate-500">Jumlah penerima bantuan menurut kelurahan.</p>

          <p
            v-if="kelurahanBars.length === 0"
            data-test="empty-kelurahan"
            class="mt-6 rounded-lg border border-dashed border-slate-200 bg-slate-50 p-6 text-center text-sm text-slate-500"
          >
            Belum ada data penerima per kelurahan.
          </p>

          <ul v-else class="mt-4 space-y-3">
            <li v-for="bar in kelurahanBars" :key="bar.label" data-test="bar-kelurahan">
              <div class="flex items-center justify-between text-sm">
                <span class="font-medium text-slate-700">{{ bar.label }}</span>
                <span class="tabular-nums text-slate-600">{{ angka(bar.value) }}</span>
              </div>
              <span class="mt-1 block h-3 overflow-hidden rounded-full bg-slate-100">
                <span
                  class="block h-full rounded-full bg-teal-700"
                  :style="{ width: bar.pct + '%' }"
                ></span>
              </span>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </section>
</template>
