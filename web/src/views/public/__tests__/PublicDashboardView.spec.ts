import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import PublicDashboardView from '../PublicDashboardView.vue'
import { api } from '@/lib/api'

vi.mock('@/lib/api', () => ({
  api: { get: vi.fn() },
}))

const mockedGet = vi.mocked(api.get)

const fixture = {
  summary: {
    total_penerima: 4321,
    total_dana: 2750000,
    jumlah_difabel: 96,
  },
  total_dana: 2750000,
  distribusi_desil: {
    '1': 120, '2': 90, '3': 60, '4': 40, '5': 0,
    '6': 0, '7': 0, '8': 0, '9': 0, '10': 12,
  },
  difabel_per_jenis: { fisik: 50, netra: 18, rungu_wicara: 28 },
  penerima_per_kelurahan: {
    'Kelurahan Bontang Lestari': 1800,
    'Kelurahan Berbas Pantai': 2521,
  },
}

describe('PublicDashboardView', () => {
  beforeEach(() => {
    mockedGet.mockReset()
  })

  it('menampilkan status memuat sebelum data tiba', () => {
    mockedGet.mockReturnValue(new Promise(() => {}))
    const wrapper = mount(PublicDashboardView)
    expect(wrapper.find('[data-test="public-dashboard-loading"]').exists()).toBe(true)
  })

  it('memanggil endpoint publik saat dipasang', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    mount(PublicDashboardView)
    await flushPromises()
    expect(mockedGet).toHaveBeenCalledWith('/public/dashboard')
  })

  it('menampilkan hero sambutan publik', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    const wrapper = mount(PublicDashboardView)
    await flushPromises()
    const hero = wrapper.get('[data-test="public-hero"]').text()
    expect(hero).toContain('Transparansi Bantuan Sosial')
    expect(hero).toContain('Bontang')
  })

  it('menampilkan total dana dalam format Rupiah', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    const wrapper = mount(PublicDashboardView)
    await flushPromises()
    expect(wrapper.get('[data-test="stat-total-dana"]').text()).toContain('Rp 2.750.000')
  })

  it('menampilkan angka total penerima dan jumlah difabel', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    const wrapper = mount(PublicDashboardView)
    await flushPromises()
    expect(wrapper.get('[data-test="stat-total-penerima"]').text()).toContain('4.321')
    expect(wrapper.get('[data-test="stat-total-difabel"]').text()).toContain('96')
  })

  it('merender satu bar per desil 1..10', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    const wrapper = mount(PublicDashboardView)
    await flushPromises()
    expect(wrapper.findAll('[data-test="bar-desil"]')).toHaveLength(10)
  })

  it('merender bar difabel per jenis dengan label Bahasa', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    const wrapper = mount(PublicDashboardView)
    await flushPromises()
    const bars = wrapper.findAll('[data-test="bar-difabel"]')
    expect(bars).toHaveLength(3)
    const text = wrapper.get('[data-test="panel-difabel"]').text()
    expect(text).toContain('Fisik')
    expect(text).toContain('Netra (Penglihatan)')
    expect(text).toContain('Rungu-Wicara')
  })

  it('merender bar penerima per kelurahan', async () => {
    mockedGet.mockResolvedValue({ data: fixture })
    const wrapper = mount(PublicDashboardView)
    await flushPromises()
    const bars = wrapper.findAll('[data-test="bar-kelurahan"]')
    expect(bars).toHaveLength(2)
    expect(wrapper.get('[data-test="panel-kelurahan"]').text()).toContain('Kelurahan Berbas Pantai')
  })

  it('menampilkan keadaan kosong saat tidak ada data difabel/kelurahan', async () => {
    mockedGet.mockResolvedValue({
      data: {
        summary: { total_penerima: 0, total_dana: 0, jumlah_difabel: 0 },
        total_dana: 0,
        distribusi_desil: {},
        difabel_per_jenis: {},
        penerima_per_kelurahan: {},
      },
    })
    const wrapper = mount(PublicDashboardView)
    await flushPromises()
    expect(wrapper.find('[data-test="empty-difabel"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="empty-kelurahan"]').exists()).toBe(true)
    // Desil tetap 1..10 walau kosong.
    expect(wrapper.findAll('[data-test="bar-desil"]')).toHaveLength(10)
  })

  it('menampilkan keadaan galat dengan tombol coba lagi', async () => {
    mockedGet.mockRejectedValue(new Error('network'))
    const wrapper = mount(PublicDashboardView)
    await flushPromises()
    expect(wrapper.find('[data-test="public-dashboard-error"]').exists()).toBe(true)
  })
})
