<script setup lang="ts">
import { ref, computed } from 'vue'
import { RouterView, RouterLink, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { roleLabel } from '@/lib/format'

interface NavItem {
  to: string
  label: string
  roles?: string[]
}

const auth = useAuthStore()
const router = useRouter()
const sidebarOpen = ref(false)

const navItems: NavItem[] = [
  { to: '/dashboard', label: 'Dasbor' },
  { to: '/households', label: 'Keluarga' },
  { to: '/individuals', label: 'Individu' },
  { to: '/programs', label: 'Program Bansos' },
  { to: '/disbursements', label: 'Penyaluran' },
  { to: '/import', label: 'Impor Data' },
  { to: '/users', label: 'Pengguna', roles: ['admin'] },
  { to: '/audit', label: 'Log Audit', roles: ['admin'] },
]

const visibleNav = computed(() =>
  navItems.filter((item) => !item.roles || auth.hasRole(...item.roles)),
)

async function handleLogout() {
  await auth.logout()
  router.push('/login')
}
</script>

<template>
  <div class="min-h-screen bg-slate-50">
    <!-- Overlay (mobile) -->
    <div
      v-if="sidebarOpen"
      class="fixed inset-0 z-20 bg-slate-900/40 lg:hidden"
      @click="sidebarOpen = false"
    />

    <!-- Sidebar -->
    <aside
      class="fixed inset-y-0 left-0 z-30 w-64 transform border-r border-slate-200 bg-white transition-transform duration-200 lg:translate-x-0"
      :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
    >
      <div class="flex h-16 items-center gap-2 border-b border-slate-200 px-5">
        <div class="flex h-8 w-8 items-center justify-center rounded-md bg-teal-700 text-sm font-bold text-white">
          DS
        </div>
        <span class="text-base font-semibold text-slate-900">DinSos Bontang</span>
      </div>
      <nav class="flex flex-col gap-1 p-3" aria-label="Navigasi utama">
        <RouterLink
          v-for="item in visibleNav"
          :key="item.to"
          :to="item.to"
          class="rounded-lg px-3 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-teal-600"
          active-class="bg-teal-50 text-teal-700"
          @click="sidebarOpen = false"
        >
          {{ item.label }}
        </RouterLink>
      </nav>
    </aside>

    <!-- Main column -->
    <div class="lg:pl-64">
      <header class="sticky top-0 z-10 flex h-16 items-center justify-between border-b border-slate-200 bg-white px-4 sm:px-6">
        <div class="flex items-center gap-3">
          <button
            type="button"
            class="rounded-md p-2 text-slate-500 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-teal-600 lg:hidden"
            aria-label="Buka menu navigasi"
            @click="sidebarOpen = true"
          >
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
            </svg>
          </button>
          <span class="text-base font-semibold text-slate-900 lg:hidden">DinSos Bontang</span>
        </div>

        <div class="flex items-center gap-3">
          <div class="text-right">
            <p class="text-sm font-medium text-slate-900">{{ auth.user?.nama }}</p>
            <span class="inline-block rounded-full bg-teal-50 px-2 py-0.5 text-xs font-medium text-teal-700">
              {{ auth.user ? roleLabel(auth.user.role) : '' }}
            </span>
          </div>
          <button
            type="button"
            class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-medium text-slate-700 transition hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-teal-600"
            @click="handleLogout"
          >
            Keluar
          </button>
        </div>
      </header>

      <main class="p-4 sm:p-6">
        <RouterView />
      </main>
    </div>
  </div>
</template>
