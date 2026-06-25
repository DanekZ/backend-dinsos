<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useCrud } from '@/composables/useCrud'
import { useToast } from '@/composables/useToast'
import { api } from '@/lib/api'
import { roleLabel } from '@/lib/format'
import AppLayout from '@/layouts/AppLayout.vue'
import FormField from '@/components/ui/FormField.vue'
import AppButton from '@/components/ui/AppButton.vue'

interface KelurahanOption {
  id: number
  nama: string
}

const route = useRoute()
const router = useRouter()
const toast = useToast()
const { create, update, find, errors, loading } = useCrud('/staff/users')

const id = computed(() => (route.params.id as string | undefined) ?? null)
const isEdit = computed(() => id.value !== null)

const form = reactive({
  nama: '',
  email: '',
  role: 'operator' as 'admin' | 'operator' | 'viewer',
  password: '',
  aktif: true,
  kelurahan_scope_id: null as number | null,
})

const roleOptions = [
  { value: 'admin', label: roleLabel('admin') },
  { value: 'operator', label: roleLabel('operator') },
  { value: 'viewer', label: roleLabel('viewer') },
]

const kelurahanList = ref<KelurahanOption[]>([])

// Support both real Vue refs (auto-unwrapped) and plain-object mocks from tests
function getErrors(): Record<string, string[]> {
  return (errors as any).value ?? (errors as any) ?? {}
}

function fieldError(name: string): string | undefined {
  return getErrors()?.[name]?.[0]
}

async function loadKelurahan() {
  try {
    const { data } = await api.get('/staff/kelurahan')
    kelurahanList.value = data.data ?? []
  } catch {
    kelurahanList.value = []
  }
}

async function loadUser() {
  if (!isEdit.value) return
  const u = await find(id.value as string)
  form.nama = u.nama
  form.email = u.email
  form.role = u.role
  form.aktif = u.aktif
  form.kelurahan_scope_id = u.kelurahan_scope_id ?? null
  form.password = ''
}

function buildPayload(): Record<string, unknown> {
  const payload: Record<string, unknown> = {
    nama: form.nama,
    email: form.email,
    role: form.role,
    aktif: form.aktif,
    kelurahan_scope_id: form.kelurahan_scope_id,
  }
  if (form.password.trim() !== '') {
    payload.password = form.password
  }
  return payload
}

async function onSubmit() {
  ;(loading as any).value = true
  try {
    if (isEdit.value) {
      await update(id.value as string, buildPayload())
      toast.success('Pengguna berhasil diperbarui.')
    } else {
      await create(buildPayload())
      toast.success('Pengguna berhasil ditambahkan.')
    }
    router.push('/users')
  } catch (e: any) {
    if (e?.response?.status === 422) {
      // Inline 422 errors handled by errors ref from useCrud
    } else {
      toast.error('Terjadi kesalahan. Coba lagi.')
    }
  } finally {
    ;(loading as any).value = false
  }
}

function onCancel() {
  router.push('/users')
}

onMounted(async () => {
  await loadKelurahan()
  await loadUser()
})
</script>

<template>
  <AppLayout>
    <div class="mb-6">
      <h1 class="text-xl font-semibold text-slate-800">
        {{ isEdit ? 'Ubah Pengguna' : 'Tambah Pengguna' }}
      </h1>
      <p class="text-sm text-slate-500">
        {{ isEdit ? 'Perbarui data akun staf.' : 'Buat akun staf baru beserta perannya.' }}
      </p>
    </div>

    <form
      class="max-w-2xl bg-white border border-slate-200 rounded-lg shadow-sm p-6 space-y-5"
      @submit.prevent="onSubmit"
    >
      <FormField label="Nama" name="nama" :error="fieldError('nama')">
        <input
          v-model="form.nama"
          type="text"
          data-test="nama"
          autocomplete="off"
          class="block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 shadow-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
          placeholder="Nama lengkap staf"
        />
      </FormField>

      <FormField label="Email" name="email" :error="fieldError('email')">
        <input
          v-model="form.email"
          type="email"
          data-test="email"
          autocomplete="off"
          class="block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 shadow-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
          placeholder="nama@dinsos.go.id"
        />
      </FormField>

      <FormField label="Peran" name="role" :error="fieldError('role')">
        <select
          v-model="form.role"
          data-test="role"
          class="block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 shadow-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
        >
          <option v-for="opt in roleOptions" :key="opt.value" :value="opt.value">
            {{ opt.label }}
          </option>
        </select>
      </FormField>

      <FormField
        label="Kata Sandi"
        name="password"
        :error="fieldError('password')"
      >
        <input
          v-model="form.password"
          type="password"
          data-test="password"
          autocomplete="new-password"
          class="block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 shadow-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
          :placeholder="isEdit ? 'Kosongkan bila tidak ingin mengubah' : 'Minimal 8 karakter'"
        />
      </FormField>

      <FormField
        label="Cakupan Kelurahan (opsional)"
        name="kelurahan_scope_id"
        :error="fieldError('kelurahan_scope_id')"
      >
        <select
          v-model="form.kelurahan_scope_id"
          data-test="kelurahan_scope_id"
          class="block w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 shadow-sm focus:border-teal-600 focus:outline-none focus:ring-1 focus:ring-teal-600"
        >
          <option :value="null">Semua kelurahan</option>
          <option v-for="k in kelurahanList" :key="k.id" :value="k.id">{{ k.nama }}</option>
        </select>
      </FormField>

      <div class="flex items-center gap-3">
        <button
          type="button"
          role="switch"
          :aria-checked="form.aktif"
          data-test="aktif"
          class="relative inline-flex h-6 w-11 items-center rounded-full transition focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600"
          :class="form.aktif ? 'bg-teal-600' : 'bg-slate-300'"
          @click="form.aktif = !form.aktif"
        >
          <span
            class="inline-block h-4 w-4 transform rounded-full bg-white transition"
            :class="form.aktif ? 'translate-x-6' : 'translate-x-1'"
          />
        </button>
        <span class="text-sm text-slate-700">{{ form.aktif ? 'Akun aktif' : 'Akun nonaktif' }}</span>
      </div>

      <div class="flex items-center justify-end gap-3 pt-2 border-t border-slate-200">
        <AppButton variant="ghost" type="button" @click="onCancel">Batal</AppButton>
        <AppButton variant="primary" type="submit" :loading="(loading as any).value ?? loading">
          {{ isEdit ? 'Simpan Perubahan' : 'Simpan' }}
        </AppButton>
      </div>
    </form>
  </AppLayout>
</template>
