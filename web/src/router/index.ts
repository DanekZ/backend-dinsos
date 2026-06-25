import {
  createRouter,
  createWebHistory,
  type Router,
  type RouteRecordRaw,
} from 'vue-router'
import AppLayout from '@/layouts/AppLayout.vue'
import AuthLayout from '@/layouts/AuthLayout.vue'
import PublicLayout from '@/layouts/PublicLayout.vue'
import PublicDashboardView from '@/views/public/PublicDashboardView.vue'
import { useAuthStore } from '@/stores/auth'

declare module 'vue-router' {
  interface RouteMeta {
    requiresAuth?: boolean
    roles?: string[]
  }
}

export const routes: RouteRecordRaw[] = [
  {
    path: '/',
    component: PublicLayout,
    children: [
      {
        path: '',
        name: 'public-dashboard',
        component: PublicDashboardView,
        meta: {},
      },
    ],
  },
  {
    path: '/login',
    component: AuthLayout,
    children: [
      {
        path: '',
        name: 'login',
        component: () => import('@/views/LoginView.vue'),
      },
    ],
  },
  {
    path: '/',
    component: AppLayout,
    meta: { requiresAuth: true },
    children: [
      { path: '', redirect: '/dashboard' },
      {
        path: 'dashboard',
        name: 'dashboard',
        component: () => import('@/views/DashboardView.vue'),
      },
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
  {
    path: '/:pathMatch(.*)*',
    redirect: '/dashboard',
  },
]

export function attachGuards(router: Router): void {
  router.beforeEach(async (to) => {
    const auth = useAuthStore()

    // If token is present but user is null, try to restore user via fetchMe
    if (auth.token && !auth.user) {
      try {
        await auth.fetchMe()
      } catch {
        // fetchMe failed (e.g. expired token) — clear auth state
        await auth.logout()
        if (to.path !== '/login') {
          return { path: '/login' }
        }
        return true
      }
    }

    // Authenticated user trying to visit login → redirect to dashboard
    if (auth.isAuthenticated && to.name === 'login') {
      return { path: '/dashboard' }
    }

    // Protected route but not authenticated → redirect to login
    if (to.meta.requiresAuth && !auth.isAuthenticated) {
      return { path: '/login' }
    }

    // Route requires specific roles and user doesn't have them → forbidden
    if (to.meta.roles && !auth.hasRole(...to.meta.roles)) {
      return { path: '/forbidden' }
    }

    return true
  })
}

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
})

attachGuards(router)

export default router
