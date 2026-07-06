<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const router = useRouter()
const auth = useAuthStore()
const error = ref<string | null>(null)

function cleanUrl(): URL {
  const url = new URL(window.location.href)
  url.searchParams.delete('token')
  window.history.replaceState({}, document.title, `${url.pathname}${url.search}${url.hash}`)
  return url
}

function tokenFromUrl(): string | null {
  const token = new URL(window.location.href).searchParams.get('token')
  cleanUrl()
  return token
}

onMounted(async () => {
  const token = tokenFromUrl()
  if (!token) {
    error.value = 'Token SSO tidak ditemukan.'
    return
  }
  try {
    await auth.setTokenFromCallback(token)
    await router.push('/warga/cek-status')
  } catch {
    error.value = 'Gagal memproses masuk SSO.'
  }
})
</script>

<template>
  <section class="mx-auto max-w-md rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
    <h1 class="text-xl font-semibold text-slate-900">Memproses Masuk</h1>
    <p v-if="!error" class="mt-2 text-sm text-slate-600">Mohon tunggu sebentar.</p>
    <p v-else class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>
  </section>
</template>
