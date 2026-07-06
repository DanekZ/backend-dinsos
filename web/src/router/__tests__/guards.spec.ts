import { describe, it, expect, beforeEach, vi } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import { routes, attachGuards } from '../index'
import { useAuthStore } from '@/stores/auth'

vi.mock('@/lib/api', () => ({
  TOKEN_KEY: 'auth_token',
  api: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    delete: vi.fn(),
    interceptors: { request: { use: vi.fn() }, response: { use: vi.fn() } },
  },
}))

function makeRouter() {
  const router = createRouter({ history: createMemoryHistory(), routes })
  attachGuards(router)
  return router
}

describe('router guards', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    localStorage.clear()
  })

  it('redirects unauthenticated user from a protected route to /login', async () => {
    const router = makeRouter()
    await router.push('/households')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/login')
  })

  it('sends an operator hitting /users to /forbidden', async () => {
    const auth = useAuthStore()
    auth.token = 'tok-synthetic'
    auth.user = { id: 1, nama: 'Operator Uji', email: 'op@example.test', role: 'operator' }
    const router = makeRouter()
    await router.push('/users')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/forbidden')
  })

  it('allows an admin to reach /users', async () => {
    const auth = useAuthStore()
    auth.token = 'tok-synthetic'
    auth.user = { id: 9, nama: 'Admin Uji', email: 'admin@example.test', role: 'admin' }
    const router = makeRouter()
    await router.push('/users')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/users')
  })

  it('redirects an authenticated user away from /login to /dashboard', async () => {
    const auth = useAuthStore()
    auth.token = 'tok-synthetic'
    auth.user = { id: 2, nama: 'Viewer Uji', email: 'v@example.test', role: 'viewer' }
    const router = makeRouter()
    await router.push('/login')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/dashboard/home')
  })

  it('redirects unknown paths to the public beranda via catch-all', async () => {
    const auth = useAuthStore()
    auth.token = 'tok-synthetic'
    auth.user = { id: 3, nama: 'Admin Uji', email: 'admin@example.test', role: 'admin' }
    const router = makeRouter()
    await router.push('/jalan-tidak-ada')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/')
  })

  it('fetchMe success restores user and navigation continues to protected route', async () => {
    const auth = useAuthStore()
    auth.token = 'tok-synthetic'
    auth.user = null
    auth.fetchMe = vi.fn().mockImplementation(async () => {
      auth.user = { id: 9, nama: 'Admin Uji', email: 'admin@example.test', role: 'admin' }
    })
    auth.logout = vi.fn().mockResolvedValue(undefined)
    const router = makeRouter()
    await router.push('/dashboard')
    await router.isReady()
    expect(auth.fetchMe).toHaveBeenCalledOnce()
    expect(auth.logout).not.toHaveBeenCalled()
    expect(router.currentRoute.value.path).toBe('/dashboard/home')
  })

  it('fetchMe failure calls logout and redirects to /login', async () => {
    const auth = useAuthStore()
    auth.token = 'tok-synthetic'
    auth.user = null
    auth.fetchMe = vi.fn().mockRejectedValue(new Error('401 Unauthorized'))
    auth.logout = vi.fn().mockResolvedValue(undefined)
    const router = makeRouter()
    await router.push('/dashboard')
    await router.isReady()
    expect(auth.fetchMe).toHaveBeenCalled()
    expect(auth.logout).toHaveBeenCalled()
    expect(router.currentRoute.value.path).toBe('/login')
  })

  it('lets a guest view the public beranda at /', async () => {
    const router = makeRouter()
    await router.push('/')
    await router.isReady()
    expect(router.currentRoute.value.name).toBe('public.dashboard')
    expect(router.currentRoute.value.path).toBe('/')
  })

  it('lets a guest view /data-penerima without auth', async () => {
    const router = makeRouter()
    await router.push('/data-penerima')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/data-penerima')
  })

  it('lets a guest reach the warga login at /masuk', async () => {
    const router = makeRouter()
    await router.push('/masuk')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/masuk')
  })

  it('redirects an unauthenticated user from a warga route to /masuk (not /login)', async () => {
    const router = makeRouter()
    await router.push('/warga/cek-status')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/masuk')
  })

  it('allows a penerima to reach /warga/cek-status', async () => {
    const auth = useAuthStore()
    auth.token = 'tok-warga'
    auth.user = { id: 60, nama: 'Warga Uji', role: 'penerima' }
    const router = makeRouter()
    await router.push('/warga/cek-status')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/warga/cek-status')
  })

  it('blocks a penerima from a staff route (/households) with /forbidden', async () => {
    const auth = useAuthStore()
    auth.token = 'tok-warga'
    auth.user = { id: 61, nama: 'Warga Uji', role: 'penerima' }
    const router = makeRouter()
    await router.push('/households')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/forbidden')
  })

  it('sends a staff user hitting a warga route back to /dashboard', async () => {
    const auth = useAuthStore()
    auth.token = 'tok-staff'
    auth.user = { id: 62, nama: 'Admin Uji', email: 'a@example.test', role: 'admin' }
    const router = makeRouter()
    await router.push('/warga/cek-status')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/dashboard/home')
  })

  it('redirects an authenticated penerima away from /masuk to /warga/cek-status', async () => {
    const auth = useAuthStore()
    auth.token = 'tok-warga'
    auth.user = { id: 63, nama: 'Warga Uji', role: 'penerima' }
    const router = makeRouter()
    await router.push('/masuk')
    await router.isReady()
    expect(router.currentRoute.value.path).toBe('/warga/cek-status')
  })
})
