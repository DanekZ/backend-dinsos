<script setup lang="ts">
definePageMeta({ layout: 'default' })
useSeoMeta({ title: 'Akses Ditolak — DinSos Bontang' })
</script>

<template>
  <div class="flex min-h-[60vh] flex-col items-center justify-center text-center">
    <div class="rounded-full bg-red-50 p-4">
      <svg class="h-10 w-10 text-red-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
      </svg>
    </div>
    <h1 class="mt-4 text-2xl font-semibold text-slate-900">403 — Akses Ditolak</h1>
    <p class="mt-2 max-w-md text-slate-500">
      Anda tidak memiliki izin untuk mengakses halaman ini. Silakan hubungi administrator apabila Anda merasa ini sebuah kesalahan.
    </p>
    <NuxtLink
      to="/dashboard/home"
      class="mt-6 inline-flex items-center rounded-lg bg-teal-700 px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600 focus:ring-offset-2"
    >
      Kembali ke Dasbor
    </NuxtLink>
  </div>
</template>
