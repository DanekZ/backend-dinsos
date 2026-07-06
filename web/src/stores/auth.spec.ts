import { describe, it, expect, beforeEach, vi } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'

vi.mock('@/lib/api', () => {
  return {
    TOKEN_KEY: 'dinsos_token',
    api: {
      post: vi.fn(),
      get: vi.fn(),
    },
  }
})

import { api, TOKEN_KEY } from '@/lib/api'
import { useAuthStore } from './auth'

const mockedApi = vi.mocked(api)

describe('useAuthStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    localStorage.clear()
    vi.clearAllMocks()
  })

  it('login stores token + user and persists token to localStorage', async () => {
    mockedApi.post.mockResolvedValueOnce({
      data: {
        token: 'tok-123',
        user: { id: 1, nama: 'Petugas Uji', email: 'uji@example.test', role: 'operator' },
      },
    })

    const store = useAuthStore()
    await store.login('uji@example.test', 'rahasia99')

    expect(mockedApi.post).toHaveBeenCalledWith('/auth/login', {
      email: 'uji@example.test',
      password: 'rahasia99',
    })
    expect(store.token).toBe('tok-123')
    expect(store.user?.nama).toBe('Petugas Uji')
    expect(store.isAuthenticated).toBe(true)
    expect(localStorage.getItem(TOKEN_KEY)).toBe('tok-123')
  })

  it('logout clears state + localStorage (best effort POST)', async () => {
    mockedApi.post.mockResolvedValue({ data: {} })
    const store = useAuthStore()
    store.token = 'tok-123'
    store.user = { id: 1, nama: 'Petugas Uji', email: 'uji@example.test', role: 'admin' }
    localStorage.setItem(TOKEN_KEY, 'tok-123')

    await store.logout()

    expect(mockedApi.post).toHaveBeenCalledWith('/auth/logout')
    expect(store.token).toBeNull()
    expect(store.user).toBeNull()
    expect(store.isAuthenticated).toBe(false)
    expect(localStorage.getItem(TOKEN_KEY)).toBeNull()
  })

  it('logout still clears state even when the API call fails', async () => {
    mockedApi.post.mockRejectedValueOnce(new Error('network'))
    const store = useAuthStore()
    store.token = 'tok-123'
    localStorage.setItem(TOKEN_KEY, 'tok-123')

    await store.logout()

    expect(store.token).toBeNull()
    expect(localStorage.getItem(TOKEN_KEY)).toBeNull()
  })

  it('fetchMe loads the current user', async () => {
    mockedApi.get.mockResolvedValueOnce({
      data: { user: { id: 2, nama: 'Admin Uji', email: 'admin@example.test', role: 'admin' } },
    })
    const store = useAuthStore()
    await store.fetchMe()

    expect(mockedApi.get).toHaveBeenCalledWith('/auth/me')
    expect(store.user?.role).toBe('admin')
  })

  it('hasRole returns true only for matching roles', () => {
    const store = useAuthStore()
    store.user = { id: 1, nama: 'X', email: 'x@example.test', role: 'operator' }
    expect(store.hasRole('operator')).toBe(true)
    expect(store.hasRole('admin', 'operator')).toBe(true)
    expect(store.hasRole('admin')).toBe(false)
  })

  it('hasRole returns false when there is no user', () => {
    const store = useAuthStore()
    expect(store.hasRole('admin')).toBe(false)
  })

  it('loginPin stores a penerima token + user and persists token', async () => {
    mockedApi.post.mockResolvedValueOnce({
      data: {
        token: 'pin-tok-77',
        user: { id: 51, nama: 'Warga Uji', role: 'penerima' },
      },
    })

    const store = useAuthStore()
    await store.loginPin('6471010101010001', '123456')

    expect(mockedApi.post).toHaveBeenCalledWith('/auth/pin/login', {
      nik: '6471010101010001',
      pin: '123456',
    })
    expect(store.token).toBe('pin-tok-77')
    expect(store.user?.nama).toBe('Warga Uji')
    expect(store.user?.role).toBe('penerima')
    expect(store.isAuthenticated).toBe(true)
    expect(store.isPenerima).toBe(true)
    expect(store.isStaff).toBe(false)
    expect(localStorage.getItem(TOKEN_KEY)).toBe('pin-tok-77')
  })

  it('startSso returns the authorize_url from the API', async () => {
    mockedApi.get.mockResolvedValueOnce({
      data: { authorize_url: 'https://sso.bontang.test/oauth/authorize?client_id=dinsos&state=abc' },
    })

    const store = useAuthStore()
    const url = await store.startSso()

    expect(mockedApi.get).toHaveBeenCalledWith('/auth/sso/redirect', {
      params: { mode: 'json' },
    })
    expect(url).toBe('https://sso.bontang.test/oauth/authorize?client_id=dinsos&state=abc')
  })

  it('setTokenFromCallback stores the token then loads the user via fetchMe', async () => {
    mockedApi.get.mockResolvedValueOnce({
      data: { user: { id: 52, nama: 'Warga SSO', role: 'penerima' } },
    })

    const store = useAuthStore()
    await store.setTokenFromCallback('sso-tok-99')

    expect(store.token).toBe('sso-tok-99')
    expect(localStorage.getItem(TOKEN_KEY)).toBe('sso-tok-99')
    expect(mockedApi.get).toHaveBeenCalledWith('/auth/me')
    expect(store.user?.nama).toBe('Warga SSO')
    expect(store.isPenerima).toBe(true)
  })

  it('isStaff is true for staff roles and false for penerima', () => {
    const store = useAuthStore()
    store.user = { id: 1, nama: 'Op', role: 'operator' } as never
    expect(store.isStaff).toBe(true)
    expect(store.isPenerima).toBe(false)
    store.user = { id: 2, nama: 'Warga', role: 'penerima' } as never
    expect(store.isStaff).toBe(false)
    expect(store.isPenerima).toBe(true)
  })
})
