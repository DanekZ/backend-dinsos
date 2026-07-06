import {
  createRouter,
  createWebHistory,
  type NavigationGuardReturn,
  type Router,
  type RouteLocationNormalized,
  type RouteRecordRaw,
} from 'vue-router'
import AppLayout from '@/layouts/AppLayout.vue'
import AuthLayout from '@/layouts/AuthLayout.vue'
import PublicLayout from '@/layouts/PublicLayout.vue'
import WargaLayout from '@/layouts/WargaLayout.vue'
import { useAuthStore } from '@/stores/auth'

declare module 'vue-router' {
  interface RouteMeta {
    requiresAuth?: boolean
    roles?: string[]
    // Marks the audience so the guard routes guests correctly.
    audience?: 'public' | 'warga' | 'staff'
  }
}

export const routes: RouteRecordRaw[] = [
  // ---- PUBLIC (no auth) ----
  {
    path: '/',
    component: PublicLayout,
    meta: { audience: 'public' },
    children: [
      {
        path: '',
        name: 'public.dashboard',
        component: () => import('@/views/public/PublicDashboardView.vue'),
      },
      {
        path: 'data-penerima',
        name: 'public.penerima',
        component: () => import('@/views/public/PublicPenerimaView.vue'),
      },
    ],
  },

  // ---- GUEST WARGA (login + SSO callback; no layout chrome) ----
  {
    path: '/masuk',
    name: 'warga.login',
    meta: { audience: 'warga' },
    component: () => import('@/views/warga/WargaLoginView.vue'),
  },
  {
    path: '/auth/sso/callback',
    name: 'warga.sso-callback',
    meta: { audience: 'warga' },
    component: () => import('@/views/warga/SsoCallbackView.vue'),
  },

  // ---- WARGA (role: penerima) ----
  {
    path: '/warga',
    component: WargaLayout,
    meta: { requiresAuth: true, roles: ['penerima'], audience: 'warga' },
    children: [
      { path: '', redirect: '/warga/cek-status' },
      {
        path: 'cek-status',
        name: 'warga.cek-status',
        component: () => import('@/views/warga/CekStatusView.vue'),
      },
      {
        path: 'tautkan',
        name: 'warga.bind',
        component: () => import('@/views/warga/BindView.vue'),
      },
      {
        path: 'pin',
        name: 'warga.set-pin',
        component: () => import('@/views/warga/SetPinView.vue'),
      },
    ],
  },

  // ---- STAFF (existing; login + dashboard) ----
  {
    path: '/login',
    component: AuthLayout,
    meta: { audience: 'staff' },
    children: [
      {
        path: '',
        name: 'login',
        component: () => import('@/views/LoginView.vue'),
      },
    ],
  },
  {
    path: '/dashboard',
    component: AppLayout,
    meta: { requiresAuth: true, audience: 'staff' },
    children: [
      { path: '', redirect: '/dashboard/home' },
      {
        path: 'home',
        name: 'dashboard',
        component: () => import('@/views/DashboardView.vue'),
      },
    ],
  },
  {
    path: '/',
    component: AppLayout,
    meta: { requiresAuth: true, audience: 'staff' },
    children: [
      {
        path: 'households',
        name: 'households.list',
        component: () => import('@/views/households/HouseholdsListView.vue'),
        meta: { requiresAuth: true, roles: ['admin', 'operator', 'viewer'] },
      },
      {
        path: 'households/baru',
        name: 'households.create',
        component: () => import('@/views/households/HouseholdFormView.vue'),
        meta: { requiresAuth: true, roles: ['admin', 'operator'] },
      },
      {
        path: 'households/:id/edit',
        name: 'households.edit',
        component: () => import('@/views/households/HouseholdFormView.vue'),
        meta: { requiresAuth: true, roles: ['admin', 'operator'] },
      },
      {
        path: 'individuals',
        name: 'individuals.list',
        component: () => import('@/views/individuals/IndividualsListView.vue'),
        meta: { requiresAuth: true, roles: ['admin', 'operator', 'viewer'] },
      },
      {
        path: 'individuals/baru',
        name: 'individuals.create',
        component: () => import('@/views/individuals/IndividualFormView.vue'),
        meta: { requiresAuth: true, roles: ['admin', 'operator'] },
      },
      {
        path: 'individuals/:id/edit',
        name: 'individuals.edit',
        component: () => import('@/views/individuals/IndividualFormView.vue'),
        meta: { requiresAuth: true, roles: ['admin', 'operator'] },
      },
      {
        path: 'programs',
        name: 'programs',
        component: () => import('@/views/programs/ProgramsListView.vue'),
        meta: { requiresAuth: true, roles: ['admin', 'operator', 'viewer'] },
      },
      {
        path: 'programs/baru',
        name: 'program-baru',
        component: () => import('@/views/programs/ProgramFormView.vue'),
        meta: { requiresAuth: true, roles: ['admin', 'operator'] },
      },
      {
        path: 'programs/:id/edit',
        name: 'program-edit',
        component: () => import('@/views/programs/ProgramFormView.vue'),
        meta: { requiresAuth: true, roles: ['admin', 'operator'] },
      },
      {
        path: 'disbursements',
        name: 'disbursements.list',
        component: () => import('@/views/disbursements/DisbursementsListView.vue'),
        meta: { requiresAuth: true, roles: ['admin', 'operator', 'viewer'] },
      },
      {
        path: 'disbursements/baru',
        name: 'disbursements.create',
        component: () => import('@/views/disbursements/DisbursementFormView.vue'),
        meta: { requiresAuth: true, roles: ['admin', 'operator'] },
      },
      {
        path: 'disbursements/:id/edit',
        name: 'disbursements.edit',
        component: () => import('@/views/disbursements/DisbursementFormView.vue'),
        meta: { requiresAuth: true, roles: ['admin', 'operator'] },
      },
      {
        path: 'users',
        name: 'users',
        meta: { requiresAuth: true, roles: ['admin'] },
        component: () => import('@/views/users/UsersListView.vue'),
      },
      {
        path: 'users/baru',
        name: 'users.create',
        meta: { requiresAuth: true, roles: ['admin'] },
        component: () => import('@/views/users/UserFormView.vue'),
      },
      {
        path: 'users/:id/edit',
        name: 'users.edit',
        meta: { requiresAuth: true, roles: ['admin'] },
        component: () => import('@/views/users/UserFormView.vue'),
      },
      {
        path: 'import',
        name: 'imports',
        component: () => import('@/views/imports/ImportsListView.vue'),
        meta: { requiresAuth: true, roles: ['admin', 'operator', 'viewer'] },
      },
      {
        path: 'import/wizard',
        name: 'import-wizard',
        component: () => import('@/views/imports/ImportWizardView.vue'),
        meta: { requiresAuth: true, roles: ['admin', 'operator'] },
      },
      {
        path: 'audit',
        name: 'audit',
        meta: { roles: ['admin'] },
        component: () => import('@/views/AuditView.vue'),
      },
      {
        path: 'forbidden',
        name: 'forbidden',
        component: () => import('@/views/ForbiddenView.vue'),
      },
    ],
  },

  // ---- Catch-all: send to the public beranda ----
  {
    path: '/:pathMatch(.*)*',
    redirect: '/',
  },
]

// Where an authenticated user should land by role.
function homeFor(role: string | undefined): string {
  return role === 'penerima' ? '/warga/cek-status' : '/dashboard'
}

type AuthStore = ReturnType<typeof useAuthStore>

async function restoreUser(to: RouteLocationNormalized, auth: AuthStore) {
  if (!auth.token || auth.user) return undefined
  try {
    await auth.fetchMe()
  } catch {
    await auth.logout()
    return to.path === '/login' ? true : { path: '/login' }
  }
}

function guardGuestWarga(to: RouteLocationNormalized, auth: AuthStore): NavigationGuardReturn {
  if (to.meta.audience !== 'warga' || to.meta.requiresAuth) return undefined
  return auth.isAuthenticated ? { path: homeFor(auth.user?.role) } : true
}

function guardAuthenticated(to: RouteLocationNormalized, auth: AuthStore): NavigationGuardReturn {
  const audience = to.meta.audience
  if (auth.isAuthenticated && to.name === 'login') return { path: homeFor(auth.user?.role) }
  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { path: audience === 'warga' ? '/masuk' : '/login' }
  }
  if (auth.isPenerima && audience === 'staff') return { path: '/forbidden' }
  if (auth.isStaff && audience === 'warga') return { path: '/dashboard' }
  if (to.meta.roles && !auth.hasRole(...to.meta.roles)) return { path: '/forbidden' }
  return undefined
}

async function guardRoute(to: RouteLocationNormalized): Promise<NavigationGuardReturn> {
  const auth = useAuthStore()
  const restored = await restoreUser(to, auth)
  if (restored !== undefined) return restored
  if (to.name === 'forbidden' || to.meta.audience === 'public') return true

  const guestWarga = guardGuestWarga(to, auth)
  if (guestWarga !== undefined) return guestWarga

  const authed = guardAuthenticated(to, auth)
  return authed === undefined ? true : authed
}

export function attachGuards(router: Router): void {
  router.beforeEach((to) => guardRoute(to))
}

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
})

attachGuards(router)

export default router
