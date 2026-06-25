import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createTestingPinia } from '@pinia/testing'
import { createRouter, createWebHistory } from 'vue-router'
import ProgramFormView from '../ProgramFormView.vue'
import { api } from '@/lib/api'

vi.mock('@/lib/api', () => ({
  TOKEN_KEY: 'dinsos_token',
  api: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}))

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/programs', name: 'programs', component: { template: '<div />' } },
    { path: '/programs/baru', name: 'program-baru', component: ProgramFormView },
    { path: '/programs/:id/edit', name: 'program-edit', component: ProgramFormView },
  ],
})

function mountForm() {
  return mount(ProgramFormView, {
    global: {
      plugins: [
        router,
        createTestingPinia({ createSpy: vi.fn, stubActions: true }),
      ],
    },
  })
}

describe('ProgramFormView', () => {
  beforeEach(() => {
    vi.mocked(api.get).mockReset()
    vi.mocked(api.post).mockReset()
    vi.mocked(api.put).mockReset()
  })

  it('membuat program baru lalu redirect ke daftar', async () => {
    await router.push({ name: 'program-baru' })
    await router.isReady()
    vi.mocked(api.post).mockResolvedValue({ data: { data: { id: 9 } } })
    const wrapper = mountForm()
    await flushPromises()

    await wrapper.find('[data-test="nama"]').setValue('PKH Tahap II 2026')
    await wrapper.find('[data-test="jenis"]').setValue('pkh')
    await wrapper.find('[data-test="sumber_dana"]').setValue('apbn')
    await wrapper.find('[data-test="periode_mulai"]').setValue('2026-04-01')
    await wrapper.find('[data-test="aktif"]').setValue(true)
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(api.post).toHaveBeenCalledWith('/staff/bansos-programs', {
      nama: 'PKH Tahap II 2026',
      jenis: 'pkh',
      sumber_dana: 'apbn',
      periode_mulai: '2026-04-01',
      aktif: true,
    })
    expect(router.currentRoute.value.name).toBe('programs')
  })

  it('memuat data lama dan mengirim update saat edit', async () => {
    vi.mocked(api.get).mockResolvedValue({
      data: { data: { id: 5, nama: 'BLT Lama', jenis: 'blt', sumber_dana: 'apbd_kota', periode_mulai: '2026-02-01', aktif: false } },
    })
    vi.mocked(api.put).mockResolvedValue({ data: { data: { id: 5 } } })
    await router.push({ name: 'program-edit', params: { id: '5' } })
    await router.isReady()
    const wrapper = mountForm()
    await flushPromises()

    expect(api.get).toHaveBeenCalledWith('/staff/bansos-programs/5')
    expect((wrapper.find('[data-test="nama"]').element as HTMLInputElement).value).toBe('BLT Lama')

    await wrapper.find('[data-test="aktif"]').setValue(true)
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(api.put).toHaveBeenCalledWith('/staff/bansos-programs/5', expect.objectContaining({
      nama: 'BLT Lama',
      jenis: 'blt',
      aktif: true,
    }))
  })

  it('menampilkan error 422 inline per field', async () => {
    await router.push({ name: 'program-baru' })
    await router.isReady()
    vi.mocked(api.post).mockRejectedValue({
      response: { status: 422, data: { message: 'Data tidak valid', errors: { nama: ['Nama wajib diisi.'] } } },
    })
    const wrapper = mountForm()
    await flushPromises()

    await wrapper.find('[data-test="jenis"]').setValue('pkh')
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(wrapper.text()).toContain('Nama wajib diisi.')
  })
})
