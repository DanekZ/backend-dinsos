<script setup lang="ts">
import { onMounted, reactive, ref, computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useCrud } from '@/composables/useCrud'
import { useToast } from '@/composables/useToast'
import { jenisBansosLabel, sumberDanaLabel } from '@/lib/format'
import FormField from '@/components/ui/FormField.vue'
import AppButton from '@/components/ui/AppButton.vue'

const route = useRoute()
const router = useRouter()
const toast = useToast()
const { errors, find, create, update } = useCrud('/staff/bansos-programs')

const id = computed(() => (route.params.id ? Number(route.params.id) : null))
const isEdit = computed(() => id.value !== null)
const submitting = ref(false)

const form = reactive({
  nama: '',
  jenis: '',
  sumber_dana: '',
  periode_mulai: '',
  aktif: true,
})

const jenisOptions = Object.entries(jenisBansosLabel).map(([value, label]) => ({ value, label }))
const sumberOptions = Object.entries(sumberDanaLabel).map(([value, label]) => ({ value, label }))

onMounted(async () => {
  if (isEdit.value && id.value !== null) {
    const data = await find(id.value)
    if (data) {
      form.nama = data.nama ?? ''
      form.jenis = data.jenis ?? ''
      form.sumber_dana = data.sumber_dana ?? ''
      form.periode_mulai = data.periode_mulai ?? ''
      form.aktif = Boolean(data.aktif)
    }
  }
})

async function onSubmit() {
  submitting.value = true
  try {
    const payload = {
      nama: form.nama,
      jenis: form.jenis,
      sumber_dana: form.sumber_dana,
      periode_mulai: form.periode_mulai,
      aktif: form.aktif,
    }
    const ok = isEdit.value && id.value !== null
      ? await update(id.value, payload)
      : await create(payload)
    if (ok) router.push({ name: 'programs' })
  } catch (e: any) {
    if (e?.response?.status !== 422) {
      toast.error('Terjadi kesalahan saat menyimpan. Coba lagi.')
    }
    // 422 errors are stored in errors ref by useCrud; display inline
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div>
    <header class="mb-6">
      <h1 class="text-xl font-semibold text-slate-800">
        {{ isEdit ? 'Ubah Program Bansos' : 'Tambah Program Bansos' }}
      </h1>
      <p class="text-sm text-slate-500">Lengkapi data program bantuan sosial.</p>
    </header>

    <form
      class="bg-white border border-slate-200 rounded-lg shadow-sm p-6 max-w-2xl space-y-5"
      @submit.prevent="onSubmit"
    >
      <FormField label="Nama Program" :error="errors.nama?.[0]">
        <input
          v-model="form.nama"
          data-test="nama"
          type="text"
          placeholder="Contoh: PKH Tahap I 2026"
          class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600 focus:border-teal-600"
        />
      </FormField>

      <FormField label="Jenis Bantuan" :error="errors.jenis?.[0]">
        <select
          v-model="form.jenis"
          data-test="jenis"
          class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-teal-600 focus:border-teal-600"
        >
          <option value="" disabled>Pilih jenis bantuan</option>
          <option v-for="opt in jenisOptions" :key="opt.value" :value="opt.value">
            {{ opt.label }}
          </option>
        </select>
      </FormField>

      <FormField label="Sumber Dana" :error="errors.sumber_dana?.[0]">
        <select
          v-model="form.sumber_dana"
          data-test="sumber_dana"
          class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-teal-600 focus:border-teal-600"
        >
          <option value="" disabled>Pilih sumber dana</option>
          <option v-for="opt in sumberOptions" :key="opt.value" :value="opt.value">
            {{ opt.label }}
          </option>
        </select>
      </FormField>

      <FormField label="Periode Mulai" :error="errors.periode_mulai?.[0]">
        <input
          v-model="form.periode_mulai"
          data-test="periode_mulai"
          type="date"
          class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm tabular-nums focus:outline-none focus:ring-2 focus:ring-teal-600 focus:border-teal-600"
        />
      </FormField>

      <FormField label="Status Program" :error="errors.aktif?.[0]">
        <label class="inline-flex items-center gap-3 cursor-pointer select-none">
          <input
            v-model="form.aktif"
            data-test="aktif"
            type="checkbox"
            class="sr-only peer"
          />
          <span
            class="relative h-6 w-11 rounded-full bg-slate-300 transition-colors peer-checked:bg-teal-600 peer-focus-visible:ring-2 peer-focus-visible:ring-teal-600 peer-focus-visible:ring-offset-2 after:absolute after:top-0.5 after:left-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-transform peer-checked:after:translate-x-5"
          />
          <span class="text-sm text-slate-700">{{ form.aktif ? 'Aktif' : 'Nonaktif' }}</span>
        </label>
      </FormField>

      <div class="flex items-center gap-3 pt-2">
        <AppButton type="submit" variant="primary" :disabled="submitting">
          {{ submitting ? 'Menyimpan…' : 'Simpan' }}
        </AppButton>
        <AppButton type="button" variant="secondary" :disabled="submitting" @click="router.push({ name: 'programs' })">
          Batal
        </AppButton>
      </div>
    </form>
  </div>
</template>
