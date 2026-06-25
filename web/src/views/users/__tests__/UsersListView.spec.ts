import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createTestingPinia } from '@pinia/testing'
import { createPinia, setActivePinia } from 'pinia'
import { useAuthStore } from '@/stores/auth'
import type { Role } from '@/stores/auth'

const fetchList = vi.fn()
const remove = vi.fn()
const items = { value: [] as any[] }
const meta = { value: { current_page: 1, last_page: 1, per_page: 15, total: 0, from: 0, to: 0 } }
const loading = { value: false }

vi.mock('@/composables/useCrud', () => ({
  useCrud: () => ({ items, meta, loading, errors: { value: {} }, fetchList, remove }),
}))

const push = vi.fn()
vi.mock('vue-router', () => ({
  useRouter: () => ({ push }),
  RouterLink: { template: '<a><slot /></a>' },
}))

const success = vi.fn()
const error = vi.fn()
vi.mock('@/composables/useToast', () => ({
  useToast: () => ({ success, error }),
}))

import UsersListView from '../UsersListView.vue'

const stubs = {
  AppLayout: { template: '<div><slot /></div>' },
  Pagination: { template: '<div class="pagination-stub" />' },
}

function mountView() {
  const wrapper = mount(UsersListView, {
    global: {
      plugins: [createTestingPinia({ createSpy: vi.fn })],
      stubs,
    },
  })
  const auth = useAuthStore()
  // current logged-in user is id 1 (Admin Utama)
  auth.user = { id: 1, nama: 'Admin Utama', email: 'admin@dinsos.test', role: 'admin' } as any
  return wrapper
}

beforeEach(() => {
  vi.clearAllMocks()
  items.value = []
  loading.value = false
})

describe('UsersListView', () => {
  it('memanggil fetchList saat dimuat', async () => {
    mountView()
    await flushPromises()
    expect(fetchList).toHaveBeenCalled()
  })

  it('menampilkan baris pengguna dengan label peran dan badge status', async () => {
    items.value = [
      { id: 1, nama: 'Admin Utama', email: 'admin@dinsos.test', role: 'admin', is_break_glass: true, aktif: true, kelurahan_scope_id: null },
      { id: 2, nama: 'Operator Satu', email: 'op@dinsos.test', role: 'operator', is_break_glass: false, aktif: false, kelurahan_scope_id: 3 },
    ]
    const wrapper = mountView()
    await flushPromises()
    const text = wrapper.text()
    expect(text).toContain('Admin Utama')
    expect(text).toContain('Operator Satu')
    expect(text).toContain('Administrator')
    expect(text).toContain('Operator')
  })

  it('menonaktifkan tombol hapus pada baris milik sendiri', async () => {
    items.value = [
      { id: 1, nama: 'Admin Utama', email: 'admin@dinsos.test', role: 'admin', is_break_glass: false, aktif: true, kelurahan_scope_id: null },
      { id: 2, nama: 'Operator Satu', email: 'op@dinsos.test', role: 'operator', is_break_glass: false, aktif: true, kelurahan_scope_id: null },
    ]
    const wrapper = mountView()
    await flushPromises()
    const ownDelete = wrapper.get('[data-test="delete-1"]')
    expect((ownDelete.element as HTMLButtonElement).disabled).toBe(true)
    const otherDelete = wrapper.get('[data-test="delete-2"]')
    expect((otherDelete.element as HTMLButtonElement).disabled).toBe(false)
  })

  it('memanggil remove dan menampilkan toast saat menghapus pengguna lain', async () => {
    remove.mockResolvedValue(undefined)
    items.value = [
      { id: 2, nama: 'Operator Satu', email: 'op@dinsos.test', role: 'operator', is_break_glass: false, aktif: true, kelurahan_scope_id: null },
    ]
    const wrapper = mountView()
    await flushPromises()
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    await wrapper.get('[data-test="delete-2"]').trigger('click')
    await flushPromises()
    expect(remove).toHaveBeenCalledWith(2)
    expect(success).toHaveBeenCalled()
  })

  it('menampilkan toast error bila server menolak penghapusan (422)', async () => {
    remove.mockRejectedValue({ response: { status: 422, data: { message: 'Tidak dapat menghapus akun sendiri.' } } })
    items.value = [
      { id: 2, nama: 'Operator Satu', email: 'op@dinsos.test', role: 'operator', is_break_glass: false, aktif: true, kelurahan_scope_id: null },
    ]
    const wrapper = mountView()
    await flushPromises()
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    await wrapper.get('[data-test="delete-2"]').trigger('click')
    await flushPromises()
    expect(error).toHaveBeenCalledWith('Tidak dapat menghapus akun sendiri.')
  })
})

describe('UsersListView - RoleGate gating tombol Tambah Pengguna', () => {
  function mountWithRole(role: Role) {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.$patch({ user: { id: 1, nama: 'Pengguna Uji', email: 'uji@dinsos.test', role }, token: 't' })
    return mount(UsersListView, {
      global: {
        stubs: {
          AppLayout: { template: '<div><slot /></div>' },
          Pagination: { template: '<div class="pagination-stub" />' },
        },
      },
    })
  }

  it('menampilkan tombol Tambah Pengguna untuk admin', async () => {
    const wrapper = mountWithRole('admin')
    await flushPromises()
    expect(wrapper.text()).toContain('Tambah Pengguna')
  })

  it('menyembunyikan tombol Tambah Pengguna untuk operator', async () => {
    const wrapper = mountWithRole('operator')
    await flushPromises()
    expect(wrapper.text()).not.toContain('Tambah Pengguna')
  })
})
