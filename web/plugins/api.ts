import axios, { type AxiosInstance } from 'axios'

export const TOKEN_KEY = 'dinsos_token'

export default defineNuxtPlugin(() => {
  const config = useRuntimeConfig()
  const baseURL = (config.public.apiBaseUrl as string) ?? 'http://127.0.0.1:8000/api'

  const api: AxiosInstance = axios.create({
    baseURL,
    headers: {
      Accept: 'application/json',
    },
  })

  // Request interceptor: attach Bearer token from localStorage (client-only)
  api.interceptors.request.use((cfg) => {

    if (import.meta.client) {
      const token = localStorage.getItem(TOKEN_KEY)
      if (token) {
        cfg.headers = cfg.headers ?? {}
        cfg.headers.Authorization = `Bearer ${token}`
      }
    }
    return cfg
  })

  // Response interceptor: on 401, clear auth and redirect to /login
  api.interceptors.response.use(
    (response) => response,
    (error) => {
      if (error?.response?.status === 401) {
        if (import.meta.client) {
          localStorage.removeItem(TOKEN_KEY)
          const path = window.location.pathname
          if (path !== '/login' && path !== '/masuk') {
            // Determine redirect based on current audience
            const isWarga = path.startsWith('/warga') || path.startsWith('/masuk')
            window.location.assign(isWarga ? '/masuk' : '/login')
          }
        }
      }
      return Promise.reject(error)
    },
  )

  return {
    provide: {
      api,
    },
  }
})
