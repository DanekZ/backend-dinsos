import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createRouter, createWebHistory } from 'vue-router'
import ImportsListView from '../ImportsListView.vue'

vi.mock('@/lib/api', () => ({
  api: { get: vi.fn(), post: vi.fn() },
}))

const toastError = vi.fn()
vi.mock('@/composables/useToast', () => ({
  useToast: () => ({ error: toastError, success: vi.fn() }),
}))

import { api } from '@/lib/api'

const RoleGateStub = { name: 'RoleGate', template: '<div><slot /></div>' }
const AppButtonStub = {
  name: 'AppButton',
  props: ['variant', 'type', 'disabled', 'loading'],
  template: '<button @click="$emit(\'click\')"><slot /></button>',
}
const DataTableStub = {
  name: 'DataTable',
  props: ['columns', 'rows', 'loading'],
  template: `<table><tbody><tr v-for="(r,i) in rows" :key="i" class="data-row">
    <td><slot name="cell-status" :row="r">{{ r.status }}</slot></td>
    <td>{{ r.id }}</td></tr></tbody></table>`,
}
const StatusBadgeStub = {
  name: 'StatusBadge',
  props: ['status'],
  template: '<span class="status-badge">{{ status }}</span>',
}

function makeRouter() {
  const router = createRouter({
    history: createWebHistory(),
    routes: [
      { path: '/import', name: 'imports', component: { template: '<div />' } },
      { path: '/import/wizard', name: 'import-wizard', component: { template: '<div />' } },
    ],
  })
  router.push('/import')
  return router
}

function factory(router: ReturnType<typeof makeRouter>) {
  return mount(ImportsListView, {
    global: {
      plugins: [router],
      stubs: {
        RoleGate: RoleGateStub,
        AppButton: AppButtonStub,
        DataTable: DataTableStub,
        StatusBadge: StatusBadgeStub,
      },
    },
  })
}

describe('ImportsListView', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    toastError.mockReset()
  })

  it('memuat dan menampilkan daftar batch impor', async () => {
    vi.mocked(api.get).mockResolvedValueOnce({
      data: {
        data: [
          { id: 101, jenis: 'bansos', status: 'preview', total_rows: 9, ok_rows: 8, error_rows: 1, created_at: '2026-06-01T00:00:00Z' },
          { id: 102, jenis: 'difabel', status: 'committed', total_rows: 3, ok_rows: 3, error_rows: 0, created_at: '2026-06-02T00:00:00Z' },
        ],
        meta: { current_page: 1, last_page: 1, total: 2 },
      },
    })
    const router = makeRouter()
    const wrapper = factory(router)
    await flushPromises()

    expect(api.get).toHaveBeenCalledWith('/staff/imports', expect.anything())
    expect(wrapper.findAll('.data-row')).toHaveLength(2)
    expect(wrapper.findAll('.status-badge').map((b) => b.text())).toContain('preview')
  })

  it('memiliki tombol untuk membuka wizard impor baru', async () => {
    vi.mocked(api.get).mockResolvedValueOnce({
      data: { data: [], meta: { current_page: 1, last_page: 1, total: 0 } },
    })
    const router = makeRouter()
    const push = vi.spyOn(router, 'push')
    const wrapper = factory(router)
    await flushPromises()

    const btn = wrapper.get('[data-test="new-import"]')
    await btn.trigger('click')
    expect(push).toHaveBeenCalledWith({ name: 'import-wizard' })
  })

  it('menampilkan empty state saat tidak ada batch', async () => {
    vi.mocked(api.get).mockResolvedValueOnce({
      data: { data: [], meta: { current_page: 1, last_page: 1, total: 0 } },
    })
    const router = makeRouter()
    const wrapper = factory(router)
    await flushPromises()
    expect(wrapper.text()).toContain('Belum ada riwayat impor')
  })

  it('menampilkan toast error saat gagal memuat data', async () => {
    vi.mocked(api.get).mockRejectedValueOnce(new Error('Network Error'))
    const router = makeRouter()
    factory(router)
    await flushPromises()
    expect(toastError).toHaveBeenCalledWith('Gagal memuat data impor.')
  })
})
