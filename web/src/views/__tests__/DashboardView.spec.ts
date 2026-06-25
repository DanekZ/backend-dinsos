import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import DashboardView from '../DashboardView.vue'
import { api } from '@/lib/api'

vi.mock('@/lib/api', () => ({
  api: { get: vi.fn() },
}))

const mockedGet = vi.mocked(api.get)

const fixture = {
  summary: {
    total_penerima: 1234,
    total_kk: 567,
    total_difabel: 89,
  },
  total_dana: 1500000,
  distribusi_desil: { '1': 10, '2': 20, '3': 0, '4': 5, '5': 0, '6': 0, '7': 0, '8': 0, '9': 0, '10': 3 },
  difabel_per_jenis: { fisik: 40, netra: 12 },
  penerima_per_kelurahan: { 'Kelurahan Uji A': 700, 'Kelurahan Uji B': 534 },
}

describe('DashboardView', () => {
  beforeEach(() => {
    mockedGet.mockReset()
  })

  it('menampilkan status memuat sebelum data tiba', () => {
    mockedGet.mockReturnValue(new Promise(() => {})) // never resolves
    const wrapper = mount(DashboardView)
    expect(wrapper.find('[data-test="dashboard-loading"]').exists()).toBe(true)
  })

  it('memanggil endpoint dashboard saat dipasang', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    mount(DashboardView)
    await flushPromises()
    expect(mockedGet).toHaveBeenCalledWith('/staff/dashboard')
  })

  it('menampilkan total dana dalam format Rupiah', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    const wrapper = mount(DashboardView)
    await flushPromises()
    expect(wrapper.get('[data-test="stat-total-dana"]').text()).toContain('Rp 1.500.000')
  })

  it('menampilkan angka ringkasan penerima dan difabel', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    const wrapper = mount(DashboardView)
    await flushPromises()
    expect(wrapper.get('[data-test="stat-total-penerima"]').text()).toContain('1.234')
    expect(wrapper.get('[data-test="stat-total-difabel"]').text()).toContain('89')
  })

  it('merender satu bar per desil 1..10', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    const wrapper = mount(DashboardView)
    await flushPromises()
    expect(wrapper.findAll('[data-test="bar-desil"]')).toHaveLength(10)
  })

  it('merender bar difabel per jenis dengan label Bahasa', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    const wrapper = mount(DashboardView)
    await flushPromises()
    const bars = wrapper.findAll('[data-test="bar-difabel"]')
    expect(bars).toHaveLength(2)
    const text = wrapper.get('[data-test="panel-difabel"]').text()
    expect(text).toContain('Fisik')
    expect(text).toContain('Netra (Penglihatan)')
  })

  it('merender bar penerima per kelurahan', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    const wrapper = mount(DashboardView)
    await flushPromises()
    const bars = wrapper.findAll('[data-test="bar-kelurahan"]')
    expect(bars).toHaveLength(2)
    expect(wrapper.get('[data-test="panel-kelurahan"]').text()).toContain('Kelurahan Uji A')
  })

  it('menampilkan status kosong bila tidak ada data difabel', async () => {
    mockedGet.mockResolvedValue({ data: { ...fixture, difabel_per_jenis: {} } })
    const wrapper = mount(DashboardView)
    await flushPromises()
    expect(wrapper.find('[data-test="empty-difabel"]').exists()).toBe(true)
  })
})
