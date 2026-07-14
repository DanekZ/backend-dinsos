<script setup lang="ts">
import { rupiah, statusLabel } from '~/utils/format'

definePageMeta({ layout: 'default' })
useSeoMeta({ title: 'Ubah Penyaluran Bansos — DinSos Bontang' })

const { $api } = useNuxtApp()
const router = useRouter()
const route = useRoute()
const toast = useToast()
const crud = useCrud('/staff/bansos-disbursements')

const serverErrors = computed<Record<string, string[]>>(() => (crud.errors as any)?.value ?? {})
function fieldError(name: string) { return serverErrors.value?.[name]?.[0] }

const form = reactive({
  program_id: '', recipientType: 'individu' as 'individu' | 'keluarga',
  individual_id: '', household_id: '', periode: '', nominal: '',
  status: 'pending', tanggal_salur: '', metode: '',
})
const recipientError = ref('')
const submitting = ref(false)

const programs = ref<{ id: number; nama: string }[]>([])
const individuals = ref<{ id: number; nik: string; nama: string }[]>([])
const households = ref<{ id: number; no_kk: string }[]>([])

const statusOptions = [
  { value: 'disalurkan', label: statusLabel['disalurkan'] },
  { value: 'pending', label: statusLabel['pending'] },
  { value: 'gagal', label: statusLabel['gagal'] },
  { value: 'dibatalkan', label: statusLabel['dibatalkan'] },
]

const nominalPreview = computed(() => { const n = Number(form.nominal); return Number.isFinite(n) && form.nominal !== '' ? rupiah(n) : '-' })

onMounted(async () => {
  const [progRes, indRes, hhRes] = await Promise.all([
    $api.get('/staff/bansos-programs', { params: { per_page: 100 } }),
    $api.get('/staff/individuals', { params: { per_page: 100 } }),
    $api.get('/staff/households', { params: { per_page: 100 } }),
  ])
  programs.value = progRes.data.data
  individuals.value = indRes.data.data
  households.value = hhRes.data.data
  const data = await crud.find(Number(route.params.id))
  form.program_id = data.program_id ? String(data.program_id) : ''
  form.individual_id = data.individual_id ? String(data.individual_id) : ''
  form.household_id = data.household_id ? String(data.household_id) : ''
  form.recipientType = data.individual_id ? 'individu' : 'keluarga'
  form.periode = data.periode ?? ''; form.nominal = data.nominal != null ? String(data.nominal) : ''
  form.status = data.status ?? 'pending'; form.tanggal_salur = data.tanggal_salur ?? ''; form.metode = data.metode ?? ''
})

async function onSubmit() {
  recipientError.value = ''
  const useIndividu = form.recipientType === 'individu'
  if (!(useIndividu ? form.individual_id : form.household_id)) { recipientError.value = 'Pilih minimal satu penerima.'; return }
  submitting.value = true
  try {
    await crud.update(Number(route.params.id), {
      program_id: form.program_id ? Number(form.program_id) : null,
      individual_id: useIndividu && form.individual_id ? Number(form.individual_id) : null,
      household_id: !useIndividu && form.household_id ? Number(form.household_id) : null,
      periode: form.periode, nominal: form.nominal === '' ? 0 : Number(form.nominal),
      status: form.status, tanggal_salur: form.tanggal_salur || null, metode: form.metode || null,
    })
    toast.success('Data penyaluran berhasil diperbarui.')
    router.push('/disbursements')
  } catch (e: any) { if (e?.response?.status !== 422) toast.error('Gagal menyimpan.') }
  finally { submitting.value = false }
}
</script>

<template>
  <div class="mx-auto max-w-2xl">
    <div class="mb-6">
      <h1 class="text-xl font-semibold text-slate-800">Ubah Penyaluran Bansos</h1>
      <p class="mt-1 text-sm text-slate-500">Lengkapi data penyaluran bantuan sosial.</p>
    </div>
    <form class="space-y-5 rounded-lg border border-slate-200 bg-white p-6 shadow-sm" @submit.prevent="onSubmit">
      <UiFormField label="Program Bansos" :error="fieldError('program_id')" :required="true">
        <select v-model="form.program_id" data-test="field-program" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30">
          <option value="">Pilih program</option>
          <option v-for="p in programs" :key="p.id" :value="String(p.id)">{{ p.nama }}</option>
        </select>
      </UiFormField>
      <fieldset class="space-y-2">
        <legend class="text-sm font-medium text-slate-700">Jenis Penerima <span class="text-red-600">*</span></legend>
        <div class="flex gap-4">
          <label class="flex items-center gap-2 text-sm text-slate-700"><input v-model="form.recipientType" type="radio" value="individu" class="text-teal-600" />Individu</label>
          <label class="flex items-center gap-2 text-sm text-slate-700"><input v-model="form.recipientType" type="radio" value="keluarga" class="text-teal-600" />Keluarga</label>
        </div>
        <select v-if="form.recipientType === 'individu'" v-model="form.individual_id" data-test="field-individual" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30">
          <option value="">Pilih individu</option>
          <option v-for="i in individuals" :key="i.id" :value="String(i.id)">{{ i.nama }} — {{ i.nik }}</option>
        </select>
        <select v-else v-model="form.household_id" data-test="field-household" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30">
          <option value="">Pilih keluarga</option>
          <option v-for="h in households" :key="h.id" :value="String(h.id)">No. KK {{ h.no_kk }}</option>
        </select>
        <p v-if="recipientError" class="text-sm text-red-600">{{ recipientError }}</p>
      </fieldset>
      <UiFormField label="Periode (YYYY-MM)" :error="fieldError('periode')" :required="true">
        <input v-model="form.periode" data-test="field-periode" type="month" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30" />
      </UiFormField>
      <UiFormField label="Nominal (Rp)" :error="fieldError('nominal')" :required="true">
        <input v-model="form.nominal" data-test="field-nominal" type="number" min="0" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm tabular-nums focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30" />
        <p class="mt-1 text-xs text-slate-500">Pratinjau: {{ nominalPreview }}</p>
      </UiFormField>
      <UiFormField label="Status" :error="fieldError('status')" :required="true">
        <select v-model="form.status" data-test="field-status" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30">
          <option v-for="s in statusOptions" :key="s.value" :value="s.value">{{ s.label }}</option>
        </select>
      </UiFormField>
      <UiFormField label="Tanggal Salur" :error="fieldError('tanggal_salur')">
        <input v-model="form.tanggal_salur" data-test="field-tanggal" type="date" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30" />
      </UiFormField>
      <UiFormField label="Metode Penyaluran" :error="fieldError('metode')">
        <input v-model="form.metode" data-test="field-metode" type="text" placeholder="Contoh: Transfer Bank, Tunai" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30" />
      </UiFormField>
      <div class="flex justify-end gap-3 pt-2">
        <UiAppButton variant="secondary" type="button" @click="router.push('/disbursements')">Batal</UiAppButton>
        <UiAppButton variant="primary" type="submit" :loading="submitting">Simpan Perubahan</UiAppButton>
      </div>
    </form>
  </div>
</template>
