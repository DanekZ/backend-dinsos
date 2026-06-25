import { describe, it, expect, vi, beforeEach } from 'vitest'
import { nextTick } from 'vue'
import { mount, flushPromises } from '@vue/test-utils'
import PublicPenerimaView from '../PublicPenerimaView.vue'

vi.mock('@/lib/api', () => ({
  TOKEN_KEY: 'dinsos_token',
  api: { get: vi.fn() },
}))

import { api } from '@/lib/api'

const mockedGet = vi.mocked(api.get)

function makePage(overrides: Record<string, unknown> = {}) {
  return {
    data: {
      data: [
        {
          nama_mask: 'Bu*** S***',
          kelurahan: 'Bontang Baru',
          program: 'PKH 2026',
          jenis: 'pkh',
          periode: '2026-06',
          status: 'disalurkan',
        },
        {
          nama_mask: 'Pa*** R***',
          kelurahan: 'Api-Api',
          program: 'BPNT Tahap 2',
          jenis: 'bpnt',
          periode: '2026-06',
          status: 'pending',
        },
      ],
      meta: { current_page: 1, last_page: 3, from: 1, to: 2, total: 6, per_page: 2 },
      ...overrides,
    },
  }
}

const layoutStub = {
  name: 'PublicLayout',
  template: '<div><slot /></div>',
}

function mountView() {
  return mount(PublicPenerimaView, {
    global: {
      stubs: { PublicLayout: layoutStub },
    },
  })
}

describe('PublicPenerimaView', () => {
  beforeEach(() => {
    mockedGet.mockReset()
    mockedGet.mockResolvedValue(makePage())
  })

  it('fetches and renders masked rows from the public endpoint', async () => {
    const wrapper = mountView()
    await flushPromises()

    expect(mockedGet).toHaveBeenCalledWith('/public/penerima', { params: { page: 1 } })

    const text = wrapper.text()
    expect(text).toContain('Bu*** S***')
    expect(text).toContain('Pa*** R***')
    // jenis is mapped via jenisBansosLabel
    expect(text).toContain('Program Keluarga Harapan (PKH)')
    // status via StatusBadge label map
    expect(text).toContain('Disalurkan')

    const rows = wrapper.findAll('.data-row')
    expect(rows.length).toBe(2)
  })

  it('renders no plaintext PII (NIK / alamat) keys', async () => {
    const wrapper = mountView()
    await flushPromises()

    const html = wrapper.html()
    expect(html).not.toMatch(/\bnik\b/i)
    expect(html).not.toMatch(/\balamat\b/i)
    // 16-digit NIK pattern must never appear
    expect(html).not.toMatch(/\d{16}/)
  })

  it('shows the UU PDP masking note', async () => {
    const wrapper = mountView()
    await flushPromises()
    expect(wrapper.text()).toContain('Nama disamarkan demi perlindungan data pribadi (UU PDP)')
  })

  it('re-fetches with the jenis filter param when it changes', async () => {
    const wrapper = mountView()
    await flushPromises()
    mockedGet.mockClear()

    await wrapper.get('[data-test="filter-jenis"]').setValue('pkh')
    await flushPromises()

    expect(mockedGet).toHaveBeenCalledWith('/public/penerima', {
      params: { page: 1, jenis: 'pkh' },
    })
  })

  it('re-fetches with the periode filter param when it changes', async () => {
    const wrapper = mountView()
    await flushPromises()
    mockedGet.mockClear()

    await wrapper.get('[data-test="filter-periode"]').setValue('2026-06')
    await flushPromises()

    expect(mockedGet).toHaveBeenCalledWith('/public/penerima', {
      params: { page: 1, periode: '2026-06' },
    })
  })

  it('wires pagination to fetch the next page', async () => {
    const wrapper = mountView()
    await flushPromises()
    mockedGet.mockClear()

    await wrapper.get('[data-test="next"]').trigger('click')
    await flushPromises()

    expect(mockedGet).toHaveBeenCalledWith('/public/penerima', { params: { page: 2 } })
  })

  it('shows an empty state when the endpoint returns no rows', async () => {
    mockedGet.mockResolvedValue(makePage({ data: [], meta: { current_page: 1, last_page: 1, from: null, to: null, total: 0, per_page: 15 } }))
    const wrapper = mountView()
    await flushPromises()
    expect(wrapper.text()).toContain('Belum ada data penerima untuk filter ini.')
  })

  it('shows the loading indicator while the request is in flight', async () => {
    // Return a never-resolving promise so the loading state stays active
    let resolveGet!: (v: unknown) => void
    mockedGet.mockReturnValueOnce(new Promise((resolve) => { resolveGet = resolve }))

    const wrapper = mountView()
    // Wait for Vue to commit the initial render (loading = true set in onMounted → load())
    await nextTick()
    // Before the promise resolves, the loading row must be visible
    expect(wrapper.find('[data-test="table-loading"]').exists()).toBe(true)

    // Resolve to avoid dangling promise / teardown warnings
    resolveGet(makePage())
    await flushPromises()
    expect(wrapper.find('[data-test="table-loading"]').exists()).toBe(false)
  })
})
