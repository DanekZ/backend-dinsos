// https://nuxt.com/docs/api/configuration/nuxt-config
export default defineNuxtConfig({
  compatibilityDate: '2024-11-01',
  devtools: { enabled: true },

  // Hybrid SSR: public pages get SSR, protected pages run client-only
  routeRules: {
    // Public (SSR for SEO)
    '/': { ssr: true },
    '/data-penerima': { ssr: true },

    // Auth flows & protected pages (client-only; use localStorage token)
    '/login': { ssr: false },
    '/masuk': { ssr: false },
    '/auth/**': { ssr: false },
    '/warga/**': { ssr: false },
    '/dashboard': { ssr: false },
    '/dashboard/**': { ssr: false },
    '/households/**': { ssr: false },
    '/individuals/**': { ssr: false },
    '/programs/**': { ssr: false },
    '/disbursements/**': { ssr: false },
    '/import/**': { ssr: false },
    '/users/**': { ssr: false },
    '/audit': { ssr: false },
    '/forbidden': { ssr: false },
  },

  modules: ['@pinia/nuxt', '@nuxtjs/tailwindcss'],

  // Tailwind config
  tailwindcss: {
    cssPath: '~/assets/main.css',
  },

  runtimeConfig: {
    public: {
      apiBaseUrl: 'http://127.0.0.1:8000/api',
    },
  },

  // Auto-import stores alongside composables
  imports: {
    dirs: ['stores', 'composables'],
  },

  // Path alias @/ → ~/  (Nuxt default is ~/ which equals project root)
  alias: {
    '@': '<rootDir>',
  },
})
