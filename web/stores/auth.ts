import { defineStore } from 'pinia'
import { TOKEN_KEY } from '~/plugins/api'

export type StaffRole = 'admin' | 'operator' | 'viewer'
export type Role = StaffRole | 'penerima'

export const STAFF_ROLES: StaffRole[] = ['admin', 'operator', 'viewer']

export interface AuthUser {
  id: number
  nama: string
  role: Role
  // Staff users carry an email; penerima (warga) users do not.
  email?: string
}

interface AuthState {
  user: AuthUser | null
  token: string | null
}

export const useAuthStore = defineStore('auth', {
  state: (): AuthState => ({
    user: null,
    // Only read from localStorage on the client side
    token: import.meta.client ? localStorage.getItem(TOKEN_KEY) : null,
  }),

  getters: {
    isAuthenticated: (state): boolean => !!state.token,
    isStaff: (state): boolean =>
      !!state.user && (STAFF_ROLES as string[]).includes(state.user.role),
    isPenerima: (state): boolean => state.user?.role === 'penerima',
    hasRole:
      (state) =>
      (...roles: string[]): boolean =>
        !!state.user && roles.includes(state.user.role),
  },

  actions: {
    async login(email: string, password: string): Promise<void> {
      const { $api } = useNuxtApp()
      const { data } = await $api.post<{ token: string; user: AuthUser }>('/auth/login', {
        email,
        password,
      })
      this.token = data.token
      this.user = data.user
      if (import.meta.client) localStorage.setItem(TOKEN_KEY, data.token)
    },

    // Warga (penerima) login via NIK + PIN.
    async loginPin(nik: string, pin: string): Promise<void> {
      const { $api } = useNuxtApp()
      const { data } = await $api.post<{ token: string; user: AuthUser }>('/auth/pin/login', {
        nik,
        pin,
      })
      this.token = data.token
      this.user = data.user
      if (import.meta.client) localStorage.setItem(TOKEN_KEY, data.token)
    },

    // Ask the backend for the SSO authorize URL (JSON mode for the SPA).
    async startSso(): Promise<string> {
      const { $api } = useNuxtApp()
      const { data } = await $api.get<{ authorize_url: string }>('/auth/sso/redirect', {
        params: { mode: 'json' },
      })
      return data.authorize_url
    },

    // Called on the SSO callback page: persist the minted token, then load the user.
    async setTokenFromCallback(token: string): Promise<void> {
      this.token = token
      if (import.meta.client) localStorage.setItem(TOKEN_KEY, token)
      await this.fetchMe()
    },

    async logout(): Promise<void> {
      try {
        const { $api } = useNuxtApp()
        await $api.post('/auth/logout')
      } catch {
        // Best effort: clear local state regardless of the server response.
      } finally {
        this.token = null
        this.user = null
        if (import.meta.client) localStorage.removeItem(TOKEN_KEY)
      }
    },

    async fetchMe(): Promise<void> {
      const { $api } = useNuxtApp()
      const { data } = await $api.get<{ user: AuthUser }>('/auth/me')
      this.user = data.user
    },
  },
})
