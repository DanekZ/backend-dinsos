import { describe, it, expect, beforeEach, vi } from 'vitest'
import { mount, RouterLinkStub } from '@vue/test-utils'
import { setActivePinia, createPinia } from 'pinia'
import AppLayout from '../AppLayout.vue'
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

const pushMock = vi.fn()
vi.mock('vue-router', async () => {
  const actual = await vi.importActual<typeof import('vue-router')>('vue-router')
  return {
    ...actual,
    useRouter: () => ({ push: pushMock }),
    RouterView: { template: '<div />' },
  }
})

function mountLayout() {
  return mount(AppLayout, {
    global: {
      stubs: { RouterLink: RouterLinkStub },
    },
  })
}

describe('AppLayout', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    pushMock.mockClear()
    localStorage.clear()
  })

  it('hides admin-only nav items for an operator', () => {
    const auth = useAuthStore()
    auth.user = { id: 1, nama: 'Operator Uji', email: 'op@example.test', role: 'operator' }
    auth.token = 'tok-synthetic'
    const wrapper = mountLayout()
    const labels = wrapper.findAllComponents(RouterLinkStub).map((l) => l.text())
    expect(labels).toContain('Dasbor')
    expect(labels).toContain('Keluarga')
    expect(labels).not.toContain('Pengguna')
    expect(labels).not.toContain('Log Audit')
  })

  it('shows admin-only nav items for an admin', () => {
    const auth = useAuthStore()
    auth.user = { id: 9, nama: 'Admin Uji', email: 'admin@example.test', role: 'admin' }
    auth.token = 'tok-synthetic'
    const wrapper = mountLayout()
    const labels = wrapper.findAllComponents(RouterLinkStub).map((l) => l.text())
    expect(labels).toContain('Pengguna')
    expect(labels).toContain('Log Audit')
  })

  it('renders user name and role chip in the topbar', () => {
    const auth = useAuthStore()
    auth.user = { id: 1, nama: 'Budi Petugas', email: 'budi@example.test', role: 'viewer' }
    auth.token = 'tok-synthetic'
    const wrapper = mountLayout()
    expect(wrapper.text()).toContain('Budi Petugas')
    expect(wrapper.text()).toContain('Pemantau')
  })

  it('logs out and routes to /login when Keluar is clicked', async () => {
    const auth = useAuthStore()
    auth.user = { id: 1, nama: 'Admin Uji', email: 'admin@example.test', role: 'admin' }
    auth.token = 'tok-synthetic'
    const logoutSpy = vi.spyOn(auth, 'logout').mockResolvedValue(undefined)
    const wrapper = mountLayout()
    const logoutBtn = wrapper
      .findAll('button')
      .find((b) => b.text() === 'Keluar')!
    await logoutBtn.trigger('click')
    await Promise.resolve()
    expect(logoutSpy).toHaveBeenCalledOnce()
    expect(pushMock).toHaveBeenCalledWith('/login')
  })
})
