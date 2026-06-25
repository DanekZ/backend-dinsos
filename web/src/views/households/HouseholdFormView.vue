<script setup lang="ts">
import { ref, reactive, computed, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { api } from '@/lib/api'
import { useCrud } from '@/composables/useCrud'
import { useToast } from '@/composables/useToast'
import FormField from '@/components/ui/FormField.vue'
import AppButton from '@/components/ui/AppButton.vue'

interface Kelurahan { id: number; nama: string }

const router = useRouter()
const route = useRoute()
const toast = useToast()
const { errors, find, create, update } = useCrud('/staff/households')

const isEdit = computed(() => !!route.params.id)
const submitting = ref(false)
const kelurahanOptions = ref<Kelurahan[]>([])
const desilOptions = Array.from({ length: 10 }, (_, i) => i + 1)

const form = reactive({
  no_kk: '',
  kelurahan_id: '',
  alamat: '',
  desil: '',
})

function fieldError(name: string): string | undefined {
  return errors.value?.[name]?.[0]
}

async function loadKelurahan() {
  try {
    const res = await api.get('/staff/kelurahan')
    kelurahanOptions.value = res.data.data ?? res.data
  } catch {
    kelurahanOptions.value = []
  }
}

async function loadExisting() {
  if (!route.params.id) return
  const data = await find(route.params.id as string)
  form.no_kk = data.no_kk ?? ''
  form.kelurahan_id = data.kelurahan_id != null ? String(data.kelurahan_id) : ''
  form.alamat = data.alamat ?? ''
  form.desil = data.desil != null ? String(data.desil) : ''
}

function buildPayload() {
  return {
    no_kk: form.no_kk,
    kelurahan_id: Number(form.kelurahan_id),
    alamat: form.alamat,
    desil: Number(form.desil),
  }
}

async function onSubmit() {
  submitting.value = true
  try {
    const payload = buildPayload()
    if (isEdit.value) {
      await update(route.params.id as string, payload)
      toast.success('Data keluarga berhasil diperbarui.')
    } else {
      await create(payload)
      toast.success('Data keluarga berhasil ditambahkan.')
    }
    router.push({ name: 'households.list' })
  } catch {
    // 422 errors surfaced via errors ref from useCrud; stay on form
  } finally {
    submitting.value = false
  }
}

function onCancel() {
  router.push({ name: 'households.list' })
}

onMounted(() => {
  loadKelurahan()
  loadExisting()
})
</script>

<template>
  <section class="max-w-2xl">
    <header class="mb-6">
      <h1 class="text-xl font-semibold text-slate-800">
        {{ isEdit ? 'Ubah Data Keluarga' : 'Tambah Data Keluarga' }}
      </h1>
      <p class="mt-1 text-sm text-slate-500">Lengkapi informasi Kartu Keluarga di bawah ini.</p>
    </header>

    <form class="space-y-5 rounded-lg border border-slate-200 bg-white p-6 shadow-sm" @submit.prevent="onSubmit">
      <FormField label="No. KK" :error="fieldError('no_kk')">
        <input
          v-model="form.no_kk"
          data-test="field-no_kk"
          type="text"
          inputmode="numeric"
          maxlength="16"
          placeholder="16 digit nomor Kartu Keluarga"
          class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm tabular-nums text-slate-800 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
        />
      </FormField>

      <FormField label="Kelurahan" :error="fieldError('kelurahan_id')">
        <select
          v-model="form.kelurahan_id"
          data-test="field-kelurahan_id"
          class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
        >
          <option value="" disabled>Pilih kelurahan</option>
          <option v-for="k in kelurahanOptions" :key="k.id" :value="String(k.id)">{{ k.nama }}</option>
        </select>
      </FormField>

      <FormField label="Alamat" :error="fieldError('alamat')">
        <textarea
          v-model="form.alamat"
          data-test="field-alamat"
          rows="3"
          placeholder="Alamat lengkap sesuai Kartu Keluarga"
          class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
        ></textarea>
      </FormField>

      <FormField label="Desil" :error="fieldError('desil')">
        <select
          v-model="form.desil"
          data-test="field-desil"
          class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
        >
          <option value="" disabled>Pilih desil</option>
          <option v-for="d in desilOptions" :key="d" :value="String(d)">Desil {{ d }}</option>
        </select>
      </FormField>

      <div class="flex items-center justify-end gap-3 border-t border-slate-200 pt-4">
        <AppButton type="button" variant="secondary" @click="onCancel">Batal</AppButton>
        <AppButton type="submit" variant="primary" :loading="submitting">
          {{ isEdit ? 'Simpan Perubahan' : 'Simpan' }}
        </AppButton>
      </div>
    </form>
  </section>
</template>
