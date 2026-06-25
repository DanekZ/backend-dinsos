<script setup lang="ts">
import { RouterView } from 'vue-router'
</script>

<template>
  <div class="flex min-h-screen items-center justify-center bg-slate-50 px-4 py-12">
    <div class="w-full max-w-md">
      <div class="mb-6 text-center">
        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-lg bg-teal-700 text-lg font-bold text-white">
          DS
        </div>
        <h1 class="mt-3 text-xl font-semibold text-slate-900">DinSos Bontang</h1>
        <p class="text-sm text-slate-500">Sistem Administrasi Bantuan Sosial</p>
      </div>
      <div class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <RouterView />
      </div>
      <p class="mt-6 text-center text-xs text-slate-400">
        Dinas Sosial Kota Bontang
      </p>
    </div>
  </div>
</template>
