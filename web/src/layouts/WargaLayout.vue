<script setup lang="ts">
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const router = useRouter()

async function keluar(): Promise<void> {
  await auth.logout()
  await router.push('/masuk')
}
</script>

<template>
  <div class="min-h-screen bg-slate-50 text-slate-800">
    <header class="border-b border-slate-200 bg-white">
      <div class="mx-auto flex max-w-3xl flex-wrap items-center justify-between gap-3 px-4 py-4">
        <RouterLink class="text-base font-semibold text-teal-700" to="/warga/cek-status">
          Area Warga
        </RouterLink>
        <nav class="flex items-center gap-3 text-sm text-slate-600">
          <RouterLink class="hover:text-teal-700" to="/warga/cek-status">Status</RouterLink>
          <RouterLink class="hover:text-teal-700" to="/warga/tautkan">Tautkan</RouterLink>
          <RouterLink class="hover:text-teal-700" to="/warga/pin">PIN</RouterLink>
        </nav>
        <button
          type="button"
          data-test="logout"
          class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-100"
          @click="keluar"
        >
          Keluar
        </button>
      </div>
    </header>
    <main class="mx-auto max-w-3xl px-4 py-8">
      <RouterView />
    </main>
  </div>
</template>
