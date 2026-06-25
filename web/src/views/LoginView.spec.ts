import { describe, it, expect, beforeEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

const pushMock = vi.fn()
vi.mock('vue-router', () => ({
  useRouter: () => ({ push: pushMock }),
}))

vi.mock('@/lib/api', () => ({
  TOKEN_KEY: 'dinsos_token',
  api: { post: vi.fn(), get: vi.fn() },
}))

import { api } from '@/lib/api'
import LoginView from './LoginView.vue'

const mockedApi = vi.mocked(api)

function fillAndSubmit(wrapper: ReturnType<typeof mount>) {
  wrapper.get('input#email').setValue('uji@example.test')
  wrapper.get('input#password').setValue('rahasia99')
  return wrapper.get('form').trigger('submit.prevent')
}

describe('LoginView', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    localStorage.clear()
    vi.clearAllMocks()
  })

  it('logs in and redirects to /dashboard on success', async () => {
    mockedApi.post.mockResolvedValueOnce({
      data: {
        token: 'tok-123',
        user: { id: 1, nama: 'Petugas Uji', email: 'uji@example.test', role: 'admin' },
      },
    })
    const wrapper = mount(LoginView)
    await fillAndSubmit(wrapper)
    await flushPromises()

    expect(mockedApi.post).toHaveBeenCalledWith('/auth/login', {
      email: 'uji@example.test',
      password: 'rahasia99',
    })
    expect(pushMock).toHaveBeenCalledWith('/dashboard')
  })

  it('shows an error message on failed login (401)', async () => {
    mockedApi.post.mockRejectedValueOnce({
      response: { status: 401, data: { message: 'Email atau kata sandi salah.' } },
    })
    const wrapper = mount(LoginView)
    await fillAndSubmit(wrapper)
    await flushPromises()

    expect(wrapper.text()).toContain('Email atau kata sandi salah.')
    expect(pushMock).not.toHaveBeenCalled()
  })

  it('shows a generic Bahasa error when the server gives no message', async () => {
    mockedApi.post.mockRejectedValueOnce({ response: { status: 500, data: {} } })
    const wrapper = mount(LoginView)
    await fillAndSubmit(wrapper)
    await flushPromises()

    expect(wrapper.text()).toContain('Terjadi kesalahan. Silakan coba lagi.')
  })

  it('disables the submit button while loading', async () => {
    let resolveLogin!: (v: unknown) => void
    mockedApi.post.mockReturnValueOnce(
      new Promise((res) => {
        resolveLogin = res
      }) as never,
    )
    const wrapper = mount(LoginView)
    await fillAndSubmit(wrapper)
    await flushPromises()

    const button = wrapper.get('button[type="submit"]')
    expect(button.attributes('disabled')).toBeDefined()
    expect(button.text()).toContain('Memproses')

    resolveLogin({
      data: { token: 't', user: { id: 1, nama: 'A', email: 'a@b.test', role: 'admin' } },
    })
    await flushPromises()
  })
})
