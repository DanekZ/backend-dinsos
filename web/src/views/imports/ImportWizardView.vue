<script setup lang="ts">
import { ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '@/lib/api'
import { useToast } from '@/composables/useToast'
import AppButton from '@/components/ui/AppButton.vue'
import DataTable from '@/components/ui/DataTable.vue'
import RoleGate from '@/components/ui/RoleGate.vue'

interface PreviewRow {
  row_no: number
  raw_json: Record<string, unknown>
  errors: string[]
  is_valid: boolean
}
interface MappingPair {
  from: string
  to: string
}

const router = useRouter()
const toast = useToast()

const step = ref(1)
const steps = [
  { no: 1, label: 'Unggah' },
  { no: 2, label: 'Pemetaan' },
  { no: 3, label: 'Pratinjau' },
  { no: 4, label: 'Selesaikan' },
]

const jenisOptions = [
  { value: 'bansos', label: 'Bansos' },
  { value: 'desil', label: 'Desil' },
  { value: 'difabel', label: 'Difabel' },
]

// Step 1
const jenis = ref('')
const file = ref<File | null>(null)
const uploading = ref(false)
const batchId = ref<number | null>(null)

// Step 2
const mappings = ref<MappingPair[]>([{ from: '', to: '' }])

// Step 3
const staging = ref(false)
const counts = ref<{ total_rows: number; ok_rows: number; error_rows: number } | null>(null)
const rows = ref<PreviewRow[]>([])

// Step 4
const committing = ref(false)

const canUpload = computed(() => !!file.value && !!jenis.value && !uploading.value)
const canCommit = computed(
  () => !!counts.value && counts.value.error_rows === 0 && !committing.value,
)

const previewColumns = [
  { key: 'row_no', label: 'Baris' },
  { key: 'raw_json', label: 'Data' },
  { key: 'errors', label: 'Kesalahan' },
]

function onFileChange(e: Event) {
  const target = e.target as HTMLInputElement
  file.value = target.files && target.files.length > 0 ? (target.files[0] ?? null) : null
}

function addMapping() {
  mappings.value.push({ from: '', to: '' })
}

function removeMapping(index: number) {
  mappings.value.splice(index, 1)
  if (mappings.value.length === 0) mappings.value.push({ from: '', to: '' })
}

async function upload() {
  if (!canUpload.value || uploading.value) return
  uploading.value = true
  try {
    const form = new FormData()
    form.append('file', file.value as File)
    form.append('jenis', jenis.value)
    const { data } = await api.post('/staff/imports', form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
    batchId.value = data.id
    step.value = 2
  } catch {
    toast.error('Gagal mengunggah berkas.')
  } finally {
    uploading.value = false
  }
}

function toStage() {
  step.value = 3
}

async function stage() {
  if (batchId.value == null || staging.value) return
  staging.value = true
  try {
    const { data } = await api.post(`/staff/imports/${batchId.value}/stage`)
    counts.value = {
      total_rows: data.total_rows,
      ok_rows: data.ok_rows,
      error_rows: data.error_rows,
    }
    const detail = await api.get(`/staff/imports/${batchId.value}`)
    rows.value = detail.data.rows.data
  } catch {
    toast.error('Gagal memproses berkas.')
  } finally {
    staging.value = false
  }
}

async function commit() {
  if (batchId.value == null || committing.value) return
  committing.value = true
  try {
    await api.post(`/staff/imports/${batchId.value}/commit`)
    toast.success('Impor diproses di latar belakang')
    router.push({ name: 'imports' })
  } catch {
    toast.error('Gagal memulai proses impor.')
  } finally {
    committing.value = false
  }
}

function cancel() {
  router.push({ name: 'imports' })
}
</script>

<template>
  <div class="space-y-6">
    <header class="flex items-center justify-between">
      <div>
        <h1 class="text-2xl font-semibold text-slate-800">Wizard Impor</h1>
        <p class="mt-1 text-sm text-slate-500">Unggah berkas CSV lalu validasi sebelum disimpan.</p>
      </div>
      <AppButton variant="secondary" data-test="cancel-btn" @click="cancel">Batal</AppButton>
    </header>

    <!-- Stepper -->
    <ol class="flex items-center gap-2">
      <li v-for="s in steps" :key="s.no" class="flex flex-1 items-center gap-2">
        <span
          class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold"
          :class="
            step >= s.no
              ? 'bg-teal-700 text-white'
              : 'bg-slate-100 text-slate-500 ring-1 ring-inset ring-slate-200'
          "
        >
          {{ s.no }}
        </span>
        <span
          class="text-sm font-medium"
          :class="step >= s.no ? 'text-teal-700' : 'text-slate-400'"
        >
          {{ s.label }}
        </span>
        <span
          v-if="s.no < steps.length"
          class="h-px flex-1"
          :class="step > s.no ? 'bg-teal-700' : 'bg-slate-200'"
        />
      </li>
    </ol>

    <RoleGate :roles="['admin', 'operator']">
      <!-- Step 1: Upload -->
      <section
        v-if="step === 1"
        class="space-y-4 rounded-lg border border-slate-200 bg-white p-6 shadow-sm"
      >
        <h2 class="text-lg font-semibold text-slate-800">Langkah 1: Unggah Berkas</h2>
        <div>
          <label class="mb-1 block text-sm font-medium text-slate-700">Jenis Impor</label>
          <select
            v-model="jenis"
            data-test="jenis"
            class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:ring-2 focus:ring-teal-600/30 focus:outline-none"
          >
            <option value="" disabled>Pilih jenis impor</option>
            <option v-for="o in jenisOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
          </select>
        </div>
        <div>
          <label class="mb-1 block text-sm font-medium text-slate-700">Berkas CSV</label>
          <input
            type="file"
            accept=".csv,text/csv"
            class="block w-full text-sm text-slate-600 file:mr-4 file:rounded-md file:border-0 file:bg-teal-700 file:px-4 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-teal-800"
            @change="onFileChange"
          />
          <p v-if="file" class="mt-1 text-xs text-slate-500">Terpilih: {{ file.name }}</p>
        </div>
        <div class="flex justify-end">
          <AppButton
            variant="primary"
            data-test="upload-btn"
            :disabled="!canUpload"
            :loading="uploading"
            @click="upload"
          >
            Unggah &amp; Lanjut
          </AppButton>
        </div>
      </section>

      <!-- Step 2: Mapping -->
      <section
        v-else-if="step === 2"
        class="space-y-4 rounded-lg border border-slate-200 bg-white p-6 shadow-sm"
      >
        <h2 class="text-lg font-semibold text-slate-800">Langkah 2: Pemetaan Kolom (opsional)</h2>
        <p class="text-sm text-slate-500">
          Petakan nama kolom CSV ke nama field tujuan. Lewati jika nama kolom sudah sesuai.
        </p>
        <div class="space-y-2">
          <div v-for="(m, i) in mappings" :key="i" class="flex items-center gap-2">
            <input
              v-model="m.from"
              placeholder="Kolom CSV"
              class="flex-1 rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:ring-2 focus:ring-teal-600/30 focus:outline-none"
            />
            <span class="text-slate-400">&rarr;</span>
            <input
              v-model="m.to"
              placeholder="Field tujuan"
              class="flex-1 rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:ring-2 focus:ring-teal-600/30 focus:outline-none"
            />
            <button
              type="button"
              class="rounded-md px-2 py-1 text-sm text-red-600 hover:bg-red-50"
              @click="removeMapping(i)"
            >
              Hapus
            </button>
          </div>
          <button
            type="button"
            class="text-sm font-medium text-teal-700 hover:text-teal-800"
            @click="addMapping"
          >
            + Tambah pemetaan
          </button>
        </div>
        <div class="flex justify-between">
          <AppButton variant="secondary" @click="step = 1">Kembali</AppButton>
          <AppButton variant="primary" data-test="to-stage-btn" @click="toStage">
            Lanjut ke Pratinjau
          </AppButton>
        </div>
      </section>

      <!-- Step 3: Stage + Preview -->
      <section
        v-else-if="step === 3"
        class="space-y-4 rounded-lg border border-slate-200 bg-white p-6 shadow-sm"
      >
        <h2 class="text-lg font-semibold text-slate-800">Langkah 3: Validasi &amp; Pratinjau</h2>

        <div v-if="!counts" class="space-y-3">
          <p class="text-sm text-slate-500">
            Jalankan validasi untuk memeriksa berkas sebelum disimpan.
          </p>
          <AppButton
            variant="primary"
            data-test="stage-btn"
            :loading="staging"
            @click="stage"
          >
            Jalankan Validasi
          </AppButton>
        </div>

        <template v-else>
          <div class="grid grid-cols-3 gap-3">
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-4">
              <p class="text-xs text-slate-500">Total Baris</p>
              <p class="text-xl font-semibold text-slate-800 tabular-nums">
                Total Baris: {{ counts.total_rows }}
              </p>
            </div>
            <div class="rounded-lg border border-green-200 bg-green-50 p-4">
              <p class="text-xs text-green-700">Valid</p>
              <p class="text-xl font-semibold text-green-700 tabular-nums">
                Valid: {{ counts.ok_rows }}
              </p>
            </div>
            <div class="rounded-lg border border-red-200 bg-red-50 p-4">
              <p class="text-xs text-red-700">Error</p>
              <p class="text-xl font-semibold text-red-700 tabular-nums">
                Error: {{ counts.error_rows }}
              </p>
            </div>
          </div>

          <DataTable :columns="previewColumns" :rows="rows">
            <template #cell-raw_json="{ row }">
              <code class="text-xs text-slate-600">{{ JSON.stringify(row.raw_json) }}</code>
            </template>
            <template #cell-errors="{ row }">
              <span v-if="row.is_valid" class="text-xs text-green-700">Valid</span>
              <ul v-else class="space-y-0.5">
                <li v-for="(err, ei) in row.errors" :key="ei" class="text-xs text-red-600">
                  {{ err }}
                </li>
              </ul>
            </template>
          </DataTable>

          <div v-if="counts && counts.error_rows > 0" class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700">
            Terdapat {{ counts.error_rows }} baris bermasalah. Perbaiki berkas CSV dan unggah ulang sebelum menyimpan.
          </div>

          <div class="flex justify-between">
            <AppButton variant="secondary" @click="step = 2">Kembali</AppButton>
            <div class="flex items-center gap-2">
              <AppButton variant="secondary" data-test="to-commit-btn" @click="step = 4">
                Tinjau &amp; Selesaikan
              </AppButton>
              <AppButton
                variant="primary"
                data-test="commit-btn"
                :disabled="!canCommit"
                :loading="committing"
                @click="commit"
              >
                Simpan Impor
              </AppButton>
            </div>
          </div>
        </template>
      </section>

      <!-- Step 4: Commit (detail review) -->
      <section
        v-else-if="step === 4"
        class="space-y-4 rounded-lg border border-slate-200 bg-white p-6 shadow-sm"
      >
        <h2 class="text-lg font-semibold text-slate-800">Langkah 4: Selesaikan Impor</h2>
        <p v-if="counts" class="text-sm text-slate-600">
          {{ counts.ok_rows }} baris valid dari {{ counts.total_rows }} akan disimpan.
          <span v-if="counts.error_rows > 0" class="text-red-600">
            Perbaiki {{ counts.error_rows }} baris bermasalah terlebih dahulu sebelum menyimpan.
          </span>
        </p>
        <div class="flex justify-between">
          <AppButton variant="secondary" @click="step = 3">Kembali</AppButton>
          <AppButton
            variant="primary"
            data-test="commit-btn"
            :disabled="!canCommit"
            :loading="committing"
            @click="commit"
          >
            Simpan Impor
          </AppButton>
        </div>
      </section>
    </RoleGate>
  </div>
</template>
