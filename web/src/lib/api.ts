import axios, { type AxiosInstance } from 'axios'

export const TOKEN_KEY = 'dinsos_token'

const baseURL =
  (import.meta.env.VITE_API_BASE_URL as string | undefined) ?? 'http://127.0.0.1:8000/api'

export const api: AxiosInstance = axios.create({
  baseURL,
  headers: {
    Accept: 'application/json',
  },
})

// Request interceptor: attach the Bearer token from localStorage if present.
api.interceptors.request.use((config) => {
  const token = localStorage.getItem(TOKEN_KEY)
  if (token) {
    config.headers = config.headers ?? {}
    config.headers.Authorization = `Bearer ${token}`
  }
  return config
})

// Response interceptor: on 401, clear auth and redirect to /login.
api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error?.response?.status === 401) {
      localStorage.removeItem(TOKEN_KEY)
      // Avoid an import cycle with the router/store: hard-redirect.
      if (typeof window !== 'undefined' && window.location.pathname !== '/login') {
        window.location.assign('/login')
      }
    }
    return Promise.reject(error)
  },
)
