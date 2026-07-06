import { describe, it, expect, beforeEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

const pushMock = vi.fn()
vi.mock('vue-router', () => ({
  useRouter: () => ({ push: pushMock }),
  RouterLink: { template: '<a :href="to"><slot /></a>', props: ['to'] },
  RouterView: { template: '<div />' },
}))

vi.mock('@/lib/api', () => ({
  TOKEN_KEY: 'dinsos_token',
  api: { get: vi.fn(), post: vi.fn() },
}))

import { api, TOKEN_KEY } from '@/lib/api'
import WargaLoginView from '../WargaLoginView.vue'
import SsoCallbackView from '../SsoCallbackView.vue'
import CekStatusView from '../CekStatusView.vue'
import BindView from '../BindView.vue'
import SetPinView from '../SetPinView.vue'
import WargaLayout from '@/layouts/WargaLayout.vue'
import { useAuthStore } from '@/stores/auth'

const mockedApi = vi.mocked(api)

function mountView(component: unknown) {
  return mount(component, {
    global: {
      stubs: { RouterLink: { template: '<a :href="to"><slot /></a>', props: ['to'] } },
    },
  })
}

describe('warga views', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    localStorage.clear()
    pushMock.mockReset()
    vi.clearAllMocks()
  })

  it('logs in with NIK PIN and opens cek-status', async () => {
    mockedApi.post.mockResolvedValueOnce({
      data: { token: 'pin-token', user: { id: 1, nama: 'Warga Uji', role: 'penerima' } },
    })
    const wrapper = mountView(WargaLoginView)

    await wrapper.get('#nik').setValue('6474010101010001')
    await wrapper.get('#pin').setValue('123456')
    await wrapper.get('form').trigger('submit.prevent')
    await flushPromises()

    expect(mockedApi.post).toHaveBeenCalledWith('/auth/pin/login', {
      nik: '6474010101010001',
      pin: '123456',
    })
    expect(pushMock).toHaveBeenCalledWith('/warga/cek-status')
  })

  it('starts SSO via json redirect endpoint', async () => {
    const openSpy = vi.spyOn(window, 'open').mockImplementation(() => null)
    mockedApi.get.mockResolvedValueOnce({ data: { authorize_url: 'https://sso.test/auth' } })
    const wrapper = mountView(WargaLoginView)

    await wrapper.get('[data-test="sso-button"]').trigger('click')
    await flushPromises()

    expect(mockedApi.get).toHaveBeenCalledWith('/auth/sso/redirect', {
      params: { mode: 'json' },
    })
    expect(openSpy).toHaveBeenCalledWith('https://sso.test/auth', '_self')
  })

  it('strips SSO callback token, stores it, then opens cek-status', async () => {
    window.history.pushState({}, '', '/auth/sso/callback?token=sso-secret&state=abc')
    const replaceSpy = vi.spyOn(window.history, 'replaceState')
    mockedApi.get.mockResolvedValueOnce({
      data: { user: { id: 2, nama: 'Warga SSO', role: 'penerima' } },
    })

    const wrapper = mountView(SsoCallbackView)
    await flushPromises()

    expect(localStorage.getItem(TOKEN_KEY)).toBe('sso-secret')
    expect(replaceSpy).toHaveBeenCalled()
    expect(window.location.search).not.toContain('token=')
    expect(wrapper.html()).not.toContain('sso-secret')
    expect(pushMock).toHaveBeenCalledWith('/warga/cek-status')
  })

  it('loads cek-status without rendering returned NIK', async () => {
    mockedApi.get.mockResolvedValueOnce({
      data: {
        data: {
          profil: { nama: 'Andi', nik: '6474010101010001' },
          desil: 2,
          difabel: true,
          disbursements: [
            { id: 7, program_id: 3, periode: '2026-06', nominal: 150000, status: 'disalurkan' },
          ],
        },
      },
    })

    const wrapper = mountView(CekStatusView)
    await flushPromises()

    expect(mockedApi.get).toHaveBeenCalledWith('/penerima/cek-status')
    expect(wrapper.text()).toContain('Andi')
    expect(wrapper.text()).toContain('Desil 2')
    expect(wrapper.text()).toContain('Difabel')
    expect(wrapper.html()).not.toContain('6474010101010001')
  })

  it('shows bind CTA when cek-status returns 409 unlinked', async () => {
    mockedApi.get.mockRejectedValueOnce({
      response: { status: 409, data: { message: 'Akun belum tertaut ke data penerima.' } },
    })

    const wrapper = mountView(CekStatusView)
    await flushPromises()

    expect(wrapper.text()).toContain('Akun belum tertaut ke data penerima.')
    expect(wrapper.get('a[href="/warga/tautkan"]').text()).toContain('Tautkan data')
  })

  it('submits recipient binding payload', async () => {
    mockedApi.post.mockResolvedValueOnce({ data: { message: 'Akun berhasil ditautkan.' } })
    const wrapper = mountView(BindView)

    await wrapper.get('#nik').setValue('6474010101010001')
    await wrapper.get('#nama').setValue('Andi')
    await wrapper.get('#tgl_lahir').setValue('1990-01-01')
    await wrapper.get('form').trigger('submit.prevent')
    await flushPromises()

    expect(mockedApi.post).toHaveBeenCalledWith('/auth/recipient/bind', {
      nik: '6474010101010001',
      nama: 'Andi',
      tgl_lahir: '1990-01-01',
    })
    expect(wrapper.text()).toContain('Akun berhasil ditautkan.')
  })

  it('validates then stores a six digit PIN', async () => {
    mockedApi.post.mockResolvedValueOnce({ data: { message: 'PIN berhasil disimpan.' } })
    const wrapper = mountView(SetPinView)

    await wrapper.get('#pin').setValue('123456')
    await wrapper.get('#pin_confirmation').setValue('123456')
    await wrapper.get('form').trigger('submit.prevent')
    await flushPromises()

    expect(mockedApi.post).toHaveBeenCalledWith('/auth/pin/set', { pin: '123456' })
    expect(wrapper.text()).toContain('PIN berhasil disimpan.')
  })

  it('logs out from warga layout to /masuk', async () => {
    mockedApi.post.mockResolvedValueOnce({ data: {} })
    const auth = useAuthStore()
    auth.token = 'tok'
    localStorage.setItem(TOKEN_KEY, 'tok')
    const wrapper = mountView(WargaLayout)

    await wrapper.get('[data-test="logout"]').trigger('click')
    await flushPromises()

    expect(localStorage.getItem(TOKEN_KEY)).toBeNull()
    expect(pushMock).toHaveBeenCalledWith('/masuk')
  })
})
