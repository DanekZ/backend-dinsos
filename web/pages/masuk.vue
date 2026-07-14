<script setup lang="ts">
definePageMeta({ layout: false })
useSeoMeta({ title: 'Masuk Warga — DinSos Bontang' })

const router = useRouter()
const auth = useAuthStore()
const nik = ref('')
const pin = ref('')
const loading = ref(false)
const ssoLoading = ref(false)
const error = ref<string | null>(null)

function messageFrom(err: unknown): string {
  return (err as { response?: { data?: { message?: string } } }).response?.data?.message
    ?? 'Gagal masuk. Periksa kembali NIK dan PIN.'
}

async function masuk(): Promise<void> {
  loading.value = true
  error.value = null
  try {
    await auth.loginPin(nik.value, pin.value)
    await router.push('/warga/cek-status')
  } catch (err) {
    error.value = messageFrom(err)
  } finally {
    loading.value = false
  }
}

async function masukSso(): Promise<void> {
  ssoLoading.value = true
  error.value = null
  try {
    window.open(await auth.startSso(), '_self')
  } catch (err) {
    error.value = messageFrom(err)
    ssoLoading.value = false
  }
}
</script>

<template>
  <div class="flex min-h-screen items-center justify-center bg-slate-50 px-4 py-12">
    <section class="mx-auto max-w-md w-full rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
      <h1 class="text-xl font-semibold text-slate-900">Masuk Warga</h1>
      <p class="mt-2 text-sm text-slate-600">Gunakan akun SSO atau NIK dan PIN.</p>

      <button
        type="button"
        data-test="sso-button"
        class="mt-6 w-full rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:opacity-60"
        :disabled="ssoLoading || loading"
        @click="masukSso"
      >
        {{ ssoLoading ? 'Membuka SSO...' : 'Masuk dengan SSO' }}
      </button>

      <div class="my-5 border-t border-slate-200"></div>

      <form class="space-y-4" @submit.prevent="masuk">
        <label class="block text-sm font-medium text-slate-700" for="nik">NIK</label>
        <input
          id="nik"
          v-model="nik"
          autocomplete="username"
          inputmode="numeric"
          maxlength="16"
          pattern="[0-9]{16}"
          required
          class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600"
        />

        <label class="block text-sm font-medium text-slate-700" for="pin">PIN</label>
        <input
          id="pin"
          v-model="pin"
          autocomplete="current-password"
          inputmode="numeric"
          maxlength="6"
          pattern="[0-9]{6}"
          required
          type="password"
          class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600"
        />

        <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>

        <button
          type="submit"
          class="w-full rounded-lg border border-teal-700 px-4 py-2 text-sm font-semibold text-teal-800 hover:bg-teal-50 disabled:opacity-60"
          :disabled="loading || ssoLoading"
        >
          {{ loading ? 'Memproses...' : 'Masuk dengan PIN' }}
        </button>
      </form>
    </section>
  </div>
</template>
