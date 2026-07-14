<script setup lang="ts">
import { jenisBansosLabel, sumberDanaLabel } from '~/utils/format'

definePageMeta({ layout: 'default' })
useSeoMeta({ title: 'Ubah Program Bansos — DinSos Bontang' })

const router = useRouter()
const route = useRoute()
const toast = useToast()
const { errors, find, update } = useCrud('/staff/bansos-programs')
const submitting = ref(false)
const form = reactive({ nama: '', jenis: '', sumber_dana: '', periode_mulai: '', aktif: true })
const jenisOptions = Object.entries(jenisBansosLabel).map(([value, label]) => ({ value, label }))
const sumberOptions = Object.entries(sumberDanaLabel).map(([value, label]) => ({ value, label }))

onMounted(async () => {
  const data = await find(route.params.id as string)
  if (data) { form.nama = data.nama ?? ''; form.jenis = data.jenis ?? ''; form.sumber_dana = data.sumber_dana ?? ''; form.periode_mulai = data.periode_mulai ?? ''; form.aktif = Boolean(data.aktif) }
})

async function onSubmit() {
  submitting.value = true
  try {
    const payload = { nama: form.nama, jenis: form.jenis, sumber_dana: form.sumber_dana, periode_mulai: form.periode_mulai, aktif: form.aktif }
    await update(route.params.id as string, payload)
    router.push('/programs')
  } catch (e: any) {
    if (e?.response?.status !== 422) toast.error('Terjadi kesalahan saat menyimpan.')
  } finally { submitting.value = false }
}
</script>

<template>
  <div>
    <header class="mb-6">
      <h1 class="text-xl font-semibold text-slate-800">Ubah Program Bansos</h1>
      <p class="text-sm text-slate-500">Lengkapi data program bantuan sosial.</p>
    </header>
    <form class="bg-white border border-slate-200 rounded-lg shadow-sm p-6 max-w-2xl space-y-5" @submit.prevent="onSubmit">
      <UiFormField label="Nama Program" :error="(errors as any).nama?.[0]">
        <input v-model="form.nama" data-test="nama" type="text" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600" />
      </UiFormField>
      <UiFormField label="Jenis Bantuan" :error="(errors as any).jenis?.[0]">
        <select v-model="form.jenis" data-test="jenis" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-teal-600">
          <option v-for="opt in jenisOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
        </select>
      </UiFormField>
      <UiFormField label="Sumber Dana" :error="(errors as any).sumber_dana?.[0]">
        <select v-model="form.sumber_dana" data-test="sumber_dana" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-teal-600">
          <option v-for="opt in sumberOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
        </select>
      </UiFormField>
      <UiFormField label="Periode Mulai" :error="(errors as any).periode_mulai?.[0]">
        <input v-model="form.periode_mulai" data-test="periode_mulai" type="date" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm tabular-nums focus:outline-none focus:ring-2 focus:ring-teal-600" />
      </UiFormField>
      <UiFormField label="Status Program">
        <label class="inline-flex items-center gap-3 cursor-pointer select-none">
          <input v-model="form.aktif" data-test="aktif" type="checkbox" class="sr-only peer" />
          <span class="relative h-6 w-11 rounded-full bg-slate-300 transition-colors peer-checked:bg-teal-600 after:absolute after:top-0.5 after:left-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-transform peer-checked:after:translate-x-5" />
          <span class="text-sm text-slate-700">{{ form.aktif ? 'Aktif' : 'Nonaktif' }}</span>
        </label>
      </UiFormField>
      <div class="flex items-center gap-3 pt-2">
        <UiAppButton type="submit" variant="primary" :disabled="submitting">{{ submitting ? 'Menyimpan…' : 'Simpan' }}</UiAppButton>
        <UiAppButton type="button" variant="secondary" @click="router.push('/programs')">Batal</UiAppButton>
      </div>
    </form>
  </div>
</template>
