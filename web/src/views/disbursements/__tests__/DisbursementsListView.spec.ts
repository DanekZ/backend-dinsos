import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { ref } from 'vue'
import DisbursementsListView from '../DisbursementsListView.vue'

const fetchListMock = vi.fn()
const itemsRef = ref([] as any[])
const metaRef = ref(null as any)
const loadingRef = ref(false)

vi.mock('@/composables/useCrud', () => ({
  useCrud: () => ({
    items: itemsRef,
    meta: metaRef,
    loading: loadingRef,
    errors: ref({}),
    fetchList: fetchListMock,
    find: vi.fn(),
    create: vi.fn(),
    update: vi.fn(),
    remove: vi.fn(),
  }),
}))

vi.mock('@/lib/api', () => ({
  api: { get: vi.fn().mockResolvedValue({ data: { data: [] } }) },
}))

const stubs = {
  RouterLink: { template: '<a><slot /></a>' },
  Pagination: { template: '<div class="pagination-stub" />' },
  RoleGate: { template: '<div><slot /></div>' },
}

describe('DisbursementsListView', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    fetchListMock.mockReset()
    itemsRef.value = []
    metaRef.value = null
  })

  it('menampilkan nominal dalam rupiah dan badge status', async () => {
    itemsRef.value = [
      {
        id: 1,
        program: { id: 7, nama: 'Program Uji' },
        periode: '2026-01',
        nominal: 1500000,
        status: 'disalurkan',
        tanggal_salur: '2026-01-15',
      },
    ]
    metaRef.value = { current_page: 1, last_page: 1, total: 1, per_page: 15, from: 1, to: 1 }
    const wrapper = mount(DisbursementsListView, { global: { stubs } })
    await flushPromises()
    expect(wrapper.text()).toContain('Rp 1.500.000')
    expect(wrapper.text()).toContain('Program Uji')
    expect(wrapper.find('[data-test="status-badge"]').exists()).toBe(true)
  })

  it('memuat ulang daftar saat filter status diubah', async () => {
    metaRef.value = { current_page: 1, last_page: 1, total: 0, per_page: 15, from: 0, to: 0 }
    const wrapper = mount(DisbursementsListView, { global: { stubs } })
    await flushPromises()
    fetchListMock.mockClear()
    await wrapper.find('[data-test="filter-status"]').setValue('pending')
    await flushPromises()
    expect(fetchListMock).toHaveBeenCalledWith(
      expect.objectContaining({ status: 'pending', page: 1 }),
    )
  })
})
