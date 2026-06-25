import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createTestingPinia } from '@pinia/testing'
import { createRouter, createWebHistory } from 'vue-router'
import ProgramsListView from '../ProgramsListView.vue'
import { api } from '@/lib/api'

vi.mock('@/lib/api', () => ({
  TOKEN_KEY: 'dinsos_token',
  api: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}))

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', component: { template: '<div />' } },
    { path: '/programs/baru', name: 'program-baru', component: { template: '<div />' } },
    { path: '/programs/:id/edit', name: 'program-edit', component: { template: '<div />' } },
  ],
})

function mountView(role = 'admin') {
  return mount(ProgramsListView, {
    global: {
      plugins: [
        router,
        createTestingPinia({
          createSpy: vi.fn,
          initialState: { auth: { user: { id: 1, nama: 'Petugas Uji', email: 'uji@contoh.test', role }, token: 'tok' } },
          stubActions: true,
        }),
      ],
    },
  })
}

const samplePage = {
  data: [
    { id: 1, nama: 'PKH Tahap I 2026', jenis: 'pkh', sumber_dana: 'apbn', periode_mulai: '2026-01-01', aktif: true },
    { id: 2, nama: 'BLT Daerah Kota', jenis: 'blt', sumber_dana: 'apbd_kota', periode_mulai: '2026-03-15', aktif: false },
  ],
  links: { first: null, last: null, prev: null, next: null },
  meta: { current_page: 1, from: 1, last_page: 1, per_page: 15, to: 2, total: 2 },
}

describe('ProgramsListView', () => {
  beforeEach(() => {
    vi.mocked(api.get).mockReset()
    vi.mocked(api.get).mockResolvedValue({ data: samplePage })
  })

  it('memuat dan menampilkan program dengan label enum Bahasa', async () => {
    const wrapper = mountView('admin')
    await flushPromises()
    expect(api.get).toHaveBeenCalledWith('/staff/bansos-programs', expect.anything())
    const html = wrapper.html()
    expect(html).toContain('PKH Tahap I 2026')
    expect(html).toContain('Program Keluarga Harapan (PKH)')
    expect(html).toContain('APBN')
    expect(html).toContain('Bantuan Langsung Tunai (BLT)')
    expect(html).toContain('APBD Kota')
  })

  it('menampilkan badge status aktif/nonaktif', async () => {
    const wrapper = mountView('admin')
    await flushPromises()
    expect(wrapper.html()).toContain('Aktif')
    expect(wrapper.html()).toContain('Nonaktif')
  })

  it('menampilkan tombol tambah untuk admin', async () => {
    const wrapper = mountView('admin')
    await flushPromises()
    expect(wrapper.text()).toContain('Tambah Program')
  })

  it('menyembunyikan tombol tambah untuk viewer', async () => {
    const wrapper = mountView('viewer')
    await flushPromises()
    expect(wrapper.text()).not.toContain('Tambah Program')
  })
})
