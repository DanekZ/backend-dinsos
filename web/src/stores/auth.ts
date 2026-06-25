import { defineStore } from 'pinia'
import { api, TOKEN_KEY } from '@/lib/api'

export type Role = 'admin' | 'operator' | 'viewer'

export interface AuthUser {
  id: number
  nama: string
  email: string
  role: Role
}

interface AuthState {
  user: AuthUser | null
  token: string | null
}

export const useAuthStore = defineStore('auth', {
  state: (): AuthState => ({
    user: null,
    token: localStorage.getItem(TOKEN_KEY),
  }),

  getters: {
    isAuthenticated: (state): boolean => !!state.token,
    hasRole:
      (state) =>
      (...roles: string[]): boolean =>
        !!state.user && roles.includes(state.user.role),
  },

  actions: {
    async login(email: string, password: string): Promise<void> {
      const { data } = await api.post<{ token: string; user: AuthUser }>('/auth/login', {
        email,
        password,
      })
      this.token = data.token
      this.user = data.user
      localStorage.setItem(TOKEN_KEY, data.token)
    },

    async logout(): Promise<void> {
      try {
        await api.post('/auth/logout')
      } catch {
        // Best effort: clear local state regardless of the server response.
      } finally {
        this.token = null
        this.user = null
        localStorage.removeItem(TOKEN_KEY)
      }
    },

    async fetchMe(): Promise<void> {
      const { data } = await api.get<{ user: AuthUser }>('/auth/me')
      this.user = data.user
    },
  },
})
