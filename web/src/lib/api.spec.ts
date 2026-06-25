import { describe, it, expect, beforeEach, vi, afterEach } from 'vitest'
import { api, TOKEN_KEY } from './api'

describe('api 401 response interceptor', () => {
  const assignSpy = vi.fn()

  beforeEach(() => {
    localStorage.clear()
    assignSpy.mockClear()
    // jsdom location: override pathname + assign.
    Object.defineProperty(window, 'location', {
      configurable: true,
      value: { pathname: '/dashboard', assign: assignSpy },
    })
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('clears the token and redirects to /login on 401', async () => {
    localStorage.setItem(TOKEN_KEY, 'tok-123')

    // Reach the response error handler directly via the registered interceptor.
    const rejected = (api.interceptors.response as unknown as {
      handlers: { fulfilled: unknown; rejected: (e: unknown) => unknown }[]
    }).handlers.find((h) => h && typeof h.rejected === 'function')!.rejected

    await expect(rejected({ response: { status: 401 } })).rejects.toBeTruthy()

    expect(localStorage.getItem(TOKEN_KEY)).toBeNull()
    expect(assignSpy).toHaveBeenCalledWith('/login')
  })

  it('does not redirect on non-401 errors', async () => {
    localStorage.setItem(TOKEN_KEY, 'tok-123')
    const rejected = (api.interceptors.response as unknown as {
      handlers: { fulfilled: unknown; rejected: (e: unknown) => unknown }[]
    }).handlers.find((h) => h && typeof h.rejected === 'function')!.rejected

    await expect(rejected({ response: { status: 500 } })).rejects.toBeTruthy()

    expect(localStorage.getItem(TOKEN_KEY)).toBe('tok-123')
    expect(assignSpy).not.toHaveBeenCalled()
  })
})
