<script setup lang="ts">
import { ref, reactive, computed, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useCrud } from '@/composables/useCrud'
import { api } from '@/lib/api'
import { useToast } from '@/composables/useToast'
import { disabilityJenisLabel, disabilityTingkatLabel } from '@/lib/format'
import FormField from '@/components/ui/FormField.vue'
import AppButton from '@/components/ui/AppButton.vue'

const DISABILITY_JENIS = ['fisik', 'netra', 'rungu_wicara', 'mental', 'intelektual', 'ganda'] as const
const DISABILITY_TINGKAT = ['ringan', 'sedang', 'berat'] as const

interface DisabilityRow {
  jenis: string
  tingkat: string
  keterangan: string
}

interface HouseholdOption {
  id: number
  no_kk: string
  kelurahan?: { id: number; nama: string } | null
}

const router = useRouter()
const route = useRoute()
const toast = useToast()
const { errors, find, create, update } = useCrud('/staff/individuals')

const id = computed(() => (route.params.id ? Number(route.params.id) : null))
const isEdit = computed(() => id.value !== null)
const submitting = ref(false)
const households = ref<HouseholdOption[]>([])

const form = reactive({
  nik: '',
  nama: '',
  tgl_lahir: '',
  jenis_kelamin: '',
  household_id: '',
})

const disabilities = ref<DisabilityRow[]>([])

function addDisability() {
  disabilities.value.push({ jenis: 'fisik', tingkat: 'ringan', keterangan: '' })
}

function removeDisability(index: number) {
  disabilities.value.splice(index, 1)
}

async function loadHouseholds() {
  try {
    const { data } = await api.get('/staff/households', { params: { per_page: 100 } })
    households.value = data.data ?? []
  } catch {
    households.value = []
  }
}

async function loadExisting() {
  if (!isEdit.value || id.value === null) return
  const record = await find(id.value)
  if (!record) return
  form.nik = record.nik ?? ''
  form.nama = record.nama ?? ''
  form.tgl_lahir = record.tgl_lahir ? String(record.tgl_lahir).slice(0, 10) : ''
  form.jenis_kelamin = record.jenis_kelamin ?? ''
  const hhId = record.household?.id ?? record.household_id ?? null
  form.household_id = hhId !== null ? String(hhId) : ''
  disabilities.value = (record.disabilities ?? []).map((d: any) => ({
    jenis: d.jenis ?? 'fisik',
    tingkat: d.tingkat ?? 'ringan',
    keterangan: d.keterangan ?? '',
  }))
}

async function onSubmit() {
  submitting.value = true
  errors.value = {}
  const payload = {
    nik: form.nik,
    nama: form.nama,
    tgl_lahir: form.tgl_lahir,
    jenis_kelamin: form.jenis_kelamin,
    household_id: form.household_id,
    disabilities: disabilities.value.map((d) => ({
      jenis: d.jenis,
      tingkat: d.tingkat,
      keterangan: d.keterangan,
    })),
  }
  try {
    if (isEdit.value && id.value !== null) {
      await update(id.value, payload)
      toast.success('Data individu berhasil diperbarui.')
    } else {
      await create(payload)
      toast.success('Data individu berhasil ditambahkan.')
    }
    router.push({ name: 'individuals.list' })
  } catch (e: any) {
    if (e?.response?.status === 422) {
      toast.error('Periksa kembali isian formulir.')
    } else {
      toast.error('Gagal menyimpan data individu.')
    }
  } finally {
    submitting.value = false
  }
}

function onCancel() {
  router.push({ name: 'individuals.list' })
}

onMounted(async () => {
  await loadHouseholds()
  await loadExisting()
})
</script>

<template>
  <section class="mx-auto max-w-3xl space-y-6">
    <header>
      <h1 class="text-xl font-semibold text-slate-800">
        {{ isEdit ? 'Ubah Individu' : 'Tambah Individu' }}
      </h1>
      <p class="text-sm text-slate-500">Lengkapi data individu beserta informasi difabel bila ada.</p>
    </header>

    <form data-test="form" class="space-y-6" @submit.prevent="onSubmit">
      <div class="grid grid-cols-1 gap-5 rounded-lg border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2">
        <FormField label="NIK" name="nik" :errors="errors.nik">
          <input
            v-model="form.nik"
            data-test="nik"
            maxlength="16"
            inputmode="numeric"
            placeholder="16 digit NIK"
            class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm tabular-nums focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
          />
        </FormField>

        <FormField label="Nama Lengkap" name="nama" :errors="errors.nama">
          <input
            v-model="form.nama"
            data-test="nama"
            placeholder="Nama sesuai dokumen"
            class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
          />
        </FormField>

        <FormField label="Tanggal Lahir" name="tgl_lahir" :errors="errors.tgl_lahir">
          <input
            v-model="form.tgl_lahir"
            data-test="tgl_lahir"
            type="date"
            class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
          />
        </FormField>

        <FormField label="Jenis Kelamin" name="jenis_kelamin" :errors="errors.jenis_kelamin">
          <select
            v-model="form.jenis_kelamin"
            data-test="jenis_kelamin"
            class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
          >
            <option value="" disabled>Pilih jenis kelamin</option>
            <option value="L">Laki-laki</option>
            <option value="P">Perempuan</option>
          </select>
        </FormField>

        <FormField label="Kartu Keluarga" name="household_id" :errors="errors.household_id" class="sm:col-span-2">
          <select
            v-model="form.household_id"
            data-test="household_id"
            class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
          >
            <option value="" disabled>Pilih kartu keluarga</option>
            <option v-for="h in households" :key="h.id" :value="String(h.id)">
              {{ h.no_kk }} — {{ h.kelurahan?.nama ?? '-' }}
            </option>
          </select>
        </FormField>
      </div>

      <div class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex items-center justify-between">
          <div>
            <h2 class="text-base font-semibold text-slate-800">Informasi Difabel</h2>
            <p class="text-sm text-slate-500">Tambahkan satu baris untuk setiap jenis disabilitas.</p>
          </div>
          <AppButton type="button" variant="secondary" data-test="add-disability" @click="addDisability">
            Tambah Disabilitas
          </AppButton>
        </div>

        <p v-if="disabilities.length === 0" class="mt-4 text-sm text-slate-400">
          Belum ada data disabilitas. Klik "Tambah Disabilitas" jika individu menyandang difabel.
        </p>

        <div
          v-for="(row, index) in disabilities"
          :key="index"
          data-test="disability-row"
          class="mt-4 grid grid-cols-1 gap-4 rounded-md border border-slate-200 bg-slate-50 p-4 sm:grid-cols-12"
        >
          <label class="flex flex-col gap-1 text-sm sm:col-span-3">
            <span class="font-medium text-slate-600">Jenis</span>
            <select
              v-model="row.jenis"
              :data-test="`dis-jenis-${index}`"
              class="rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
            >
              <option v-for="j in DISABILITY_JENIS" :key="j" :value="j">
                {{ disabilityJenisLabel(j) }}
              </option>
            </select>
          </label>

          <label class="flex flex-col gap-1 text-sm sm:col-span-3">
            <span class="font-medium text-slate-600">Tingkat</span>
            <select
              v-model="row.tingkat"
              :data-test="`dis-tingkat-${index}`"
              class="rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
            >
              <option v-for="t in DISABILITY_TINGKAT" :key="t" :value="t">
                {{ disabilityTingkatLabel(t) }}
              </option>
            </select>
          </label>

          <label class="flex flex-col gap-1 text-sm sm:col-span-5">
            <span class="font-medium text-slate-600">Keterangan</span>
            <input
              v-model="row.keterangan"
              :data-test="`dis-keterangan-${index}`"
              placeholder="Keterangan tambahan (opsional)"
              class="rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
            />
          </label>

          <div class="flex items-end sm:col-span-1">
            <AppButton
              type="button"
              variant="danger"
              :data-test="`remove-disability-${index}`"
              @click="removeDisability(index)"
            >
              Hapus
            </AppButton>
          </div>
        </div>
      </div>

      <div class="flex justify-end gap-3">
        <AppButton type="button" variant="ghost" @click="onCancel">Batal</AppButton>
        <AppButton type="submit" variant="primary" :loading="submitting">
          {{ isEdit ? 'Simpan Perubahan' : 'Simpan' }}
        </AppButton>
      </div>
    </form>
  </section>
</template>
