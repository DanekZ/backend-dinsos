import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import { createPinia, setActivePinia } from 'pinia'

const apiGet = vi.hoisted(() => vi.fn())

vi.mock('@/lib/api', () => ({
  TOKEN_KEY: 'dinsos_token',
  api: { get: apiGet, post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}))

const fetchList = vi.fn()
const remove = vi.fn()

const items = ref<any[]>([])
const meta = ref({ current_page: 1, last_page: 1, per_page: 15, total: 0, from: 0 as number | null, to: 0 as number | null })
const loading = ref(false)

vi.mock('@/composables/useCrud', () => ({
  useCrud: () => ({
    items,
    meta,
    loading,
    errors: ref({}),
    fetchList,
    find: vi.fn(),
    create: vi.fn(),
    update: vi.fn(),
    remove,
  }),
}))

import { useAuthStore } from '@/stores/auth'
import HouseholdsListView from '../HouseholdsListView.vue'

const kelurahanRows = [
  { id: 7, nama: 'Kelurahan Uji A' },
  { id: 8, nama: 'Kelurahan Uji B' },
]

function makeRows() {
  return [
    { id: 101, no_kk: '6471000000000001', alamat: 'Jl. Contoh Uji No. 1', kelurahan_id: 7, kelurahan: { id: 7, nama: 'Kelurahan Uji A' }, desil: 3 },
    { id: 102, no_kk: '6471000000000002', alamat: 'Jl. Contoh Uji No. 2', kelurahan_id: 8, kelurahan: { id: 8, nama: 'Kelurahan Uji B' }, desil: 5 },
  ]
}

function factory(role = 'admin') {
  const pinia = createPinia()
  setActivePinia(pinia)
  const auth = useAuthStore()
  auth.user = { id: 1, nama: 'Uji', email: 'u@u.id', role: role as any }
  auth.token = 't'
  return mount(HouseholdsListView, {
    global: {
      plugins: [pinia],
      stubs: { RouterLink: { template: '<a><slot /></a>' } },
    },
  })
}

describe('HouseholdsListView', () => {
  beforeEach(() => {
    fetchList.mockReset()
    apiGet.mockReset()
    remove.mockReset()
    items.value = makeRows()
    meta.value = { current_page: 1, last_page: 2, per_page: 15, total: 2, from: 1, to: 2 }
    apiGet.mockResolvedValue({ data: { data: kelurahanRows } })
  })

  it('memuat daftar dan menampilkan baris dari respons paginasi', async () => {
    const wrapper = factory('admin')
    await flushPromises()
    expect(fetchList).toHaveBeenCalled()
    expect(wrapper.text()).toContain('6471000000000001')
    expect(wrapper.text()).toContain('Kelurahan Uji A')
  })

  it('filter desil memanggil fetchList dengan parameter', async () => {
    const wrapper = factory('admin')
    await flushPromises()
    fetchList.mockClear()
    await wrapper.get('[data-test="filter-desil"]').setValue('5')
    await flushPromises()
    expect(fetchList).toHaveBeenCalledWith(expect.objectContaining({ desil: '5' }))
  })

  it('menyembunyikan tombol Tambah untuk viewer', async () => {
    const wrapper = factory('viewer')
    await flushPromises()
    expect(wrapper.find('[data-test="tambah-btn"]').exists()).toBe(false)
  })

  it('menampilkan tombol Tambah untuk admin', async () => {
    const wrapper = factory('admin')
    await flushPromises()
    expect(wrapper.find('[data-test="tambah-btn"]').exists()).toBe(true)
  })
})
