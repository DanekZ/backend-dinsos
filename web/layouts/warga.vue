<script setup lang="ts">
import { useAuthStore } from '~/stores/auth'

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
        <NuxtLink class="text-base font-semibold text-teal-700" to="/warga/cek-status">
          Area Warga
        </NuxtLink>
        <nav class="flex items-center gap-3 text-sm text-slate-600">
          <NuxtLink class="hover:text-teal-700" to="/warga/cek-status">Status</NuxtLink>
          <NuxtLink class="hover:text-teal-700" to="/warga/tautkan">Tautkan</NuxtLink>
          <NuxtLink class="hover:text-teal-700" to="/warga/pin">PIN</NuxtLink>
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
      <slot />
    </main>
  </div>
</template>
