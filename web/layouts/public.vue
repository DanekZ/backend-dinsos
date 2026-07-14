<script setup lang="ts">
const tahun = new Date().getFullYear()
</script>

<template>
  <div class="flex min-h-screen flex-col bg-slate-50">
    <!-- Header publik -->
    <header class="border-b border-slate-200 bg-white">
      <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
        <NuxtLink to="/" class="flex items-center gap-3">
          <span
            class="flex h-9 w-9 items-center justify-center rounded-lg bg-teal-700 text-sm font-bold text-white"
            aria-hidden="true"
          >
            DS
          </span>
          <span data-test="public-title" class="text-sm font-semibold text-slate-800 sm:text-base">
            Transparansi Bansos — DinSos Bontang
          </span>
        </NuxtLink>

        <nav data-test="public-nav" class="flex items-center gap-1 sm:gap-2">
          <NuxtLink
            to="/"
            class="rounded-md px-3 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-teal-700"
          >
            Beranda
          </NuxtLink>
          <NuxtLink
            to="/data-penerima"
            class="rounded-md px-3 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-teal-700"
          >
            Data Penerima
          </NuxtLink>
          <NuxtLink
            to="/masuk"
            data-test="public-masuk"
            class="rounded-lg bg-teal-700 px-3 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-teal-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-400"
          >
            Masuk / Cek Status
          </NuxtLink>
        </nav>
      </div>
    </header>

    <!-- Konten -->
    <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6">
      <slot />
    </main>

    <!-- Footer publik -->
    <footer
      data-test="public-footer"
      class="border-t border-slate-200 bg-white py-6 text-center text-xs text-slate-500"
    >
      <p>© {{ tahun }} Dinas Sosial Kota Bontang. Data identitas penerima disamarkan.</p>
    </footer>
  </div>
</template>
