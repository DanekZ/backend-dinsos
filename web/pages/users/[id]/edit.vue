<script setup lang="ts">
import { roleLabel } from '~/utils/format'

definePageMeta({ layout: 'default' })
useSeoMeta({ title: 'Ubah Pengguna — DinSos Bontang' })

const { $api } = useNuxtApp()
const router = useRouter()
const route = useRoute()
const toast = useToast()
const { update, find, errors, loading } = useCrud('/staff/users')

const form = reactive({ nama: '', email: '', role: 'operator' as 'admin' | 'operator' | 'viewer', password: '', aktif: true, kelurahan_scope_id: null as number | null })
const roleOptions = [{ value: 'admin', label: roleLabel('admin') }, { value: 'operator', label: roleLabel('operator') }, { value: 'viewer', label: roleLabel('viewer') }]
const kelurahanList = ref<{ id: number; nama: string }[]>([])
function getErrors() { return (errors as any).value ?? {} }
function fieldError(name: string) { return getErrors()?.[name]?.[0] }

onMounted(async () => {
  try { const { data } = await $api.get('/staff/kelurahan'); kelurahanList.value = data.data ?? [] } catch { kelurahanList.value = [] }
  const u = await find(route.params.id as string)
  form.nama = u.nama; form.email = u.email; form.role = u.role; form.aktif = u.aktif; form.kelurahan_scope_id = u.kelurahan_scope_id ?? null; form.password = ''
})

async function onSubmit() {
  ;(loading as any).value = true
  try {
    const payload: Record<string, unknown> = { nama: form.nama, email: form.email, role: form.role, aktif: form.aktif, kelurahan_scope_id: form.kelurahan_scope_id }
    if (form.password.trim() !== '') payload.password = form.password
    await update(route.params.id as string, payload)
    toast.success('Pengguna berhasil diperbarui.')
    router.push('/users')
  } catch (e: any) { if (e?.response?.status !== 422) toast.error('Terjadi kesalahan.') }
  finally { ;(loading as any).value = false }
}
</script>

<template>
  <div>
    <div class="mb-6">
      <h1 class="text-xl font-semibold text-slate-800">Ubah Pengguna</h1>
      <p class="text-sm text-slate-500">Perbarui data akun staf.</p>
    </div>
    <form class="max-w-2xl bg-white border border-slate-200 rounded-lg shadow-sm p-6 space-y-5" @submit.prevent="onSubmit">
      <UiFormField label="Nama" :error="fieldError('nama')"><input v-model="form.nama" type="text" data-test="nama" class="block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 shadow-sm focus:border-teal-600 focus:outline-none focus:ring-1" /></UiFormField>
      <UiFormField label="Email" :error="fieldError('email')"><input v-model="form.email" type="email" data-test="email" class="block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 shadow-sm focus:border-teal-600 focus:outline-none focus:ring-1" /></UiFormField>
      <UiFormField label="Peran" :error="fieldError('role')">
        <select v-model="form.role" data-test="role" class="block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 shadow-sm focus:border-teal-600 focus:outline-none focus:ring-1">
          <option v-for="opt in roleOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
        </select>
      </UiFormField>
      <UiFormField label="Kata Sandi" :error="fieldError('password')"><input v-model="form.password" type="password" data-test="password" autocomplete="new-password" placeholder="Kosongkan bila tidak ingin mengubah" class="block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 shadow-sm focus:border-teal-600 focus:outline-none focus:ring-1" /></UiFormField>
      <UiFormField label="Cakupan Kelurahan (opsional)" :error="fieldError('kelurahan_scope_id')">
        <select v-model="form.kelurahan_scope_id" data-test="kelurahan_scope_id" class="block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 shadow-sm focus:border-teal-600 focus:outline-none focus:ring-1">
          <option :value="null">Semua kelurahan</option>
          <option v-for="k in kelurahanList" :key="k.id" :value="k.id">{{ k.nama }}</option>
        </select>
      </UiFormField>
      <div class="flex items-center gap-3">
        <button type="button" role="switch" :aria-checked="form.aktif" data-test="aktif" class="relative inline-flex h-6 w-11 items-center rounded-full transition" :class="form.aktif ? 'bg-teal-600' : 'bg-slate-300'" @click="form.aktif = !form.aktif">
          <span class="inline-block h-4 w-4 transform rounded-full bg-white transition" :class="form.aktif ? 'translate-x-6' : 'translate-x-1'" />
        </button>
        <span class="text-sm text-slate-700">{{ form.aktif ? 'Akun aktif' : 'Akun nonaktif' }}</span>
      </div>
      <div class="flex items-center justify-end gap-3 pt-2 border-t border-slate-200">
        <UiAppButton variant="ghost" type="button" @click="router.push('/users')">Batal</UiAppButton>
        <UiAppButton variant="primary" type="submit" :loading="(loading as any).value">Simpan Perubahan</UiAppButton>
      </div>
    </form>
  </div>
</template>
