import { useAuthStore } from '~/stores/auth'

/** Where an authenticated user should land by role. */
function homeFor(role: string | undefined): string {
  return role === 'penerima' ? '/warga/cek-status' : '/dashboard/home'
}

export default defineNuxtRouteMiddleware(async (to) => {
  // Skip middleware on server for client-only pages (routeRules ssr:false handles them)
  if (import.meta.server) return

  const auth = useAuthStore()

  // --- Restore user from token if needed ---
  if (auth.token && !auth.user) {
    try {
      await auth.fetchMe()
    } catch {
      await auth.logout()
      const dest = to.path.startsWith('/warga') ? '/masuk' : '/login'
      if (to.path !== dest) return navigateTo(dest)
      return
    }
  }

  // Always allow public audience pages (no auth needed)
  const publicPaths = ['/', '/data-penerima']
  if (publicPaths.includes(to.path)) return

  // --- Guest warga guard (not logged in + warga login page) ---
  const isWargaGuestPath = to.path === '/masuk' || to.path.startsWith('/auth/sso')
  if (isWargaGuestPath) {
    if (auth.isAuthenticated) return navigateTo(homeFor(auth.user?.role))
    return
  }

  // --- Staff login page ---
  if (to.path === '/login') {
    if (auth.isAuthenticated) return navigateTo(homeFor(auth.user?.role))
    return
  }

  // --- Warga protected routes ---
  const isWargaRoute = to.path.startsWith('/warga')
  if (isWargaRoute) {
    if (!auth.isAuthenticated) return navigateTo('/masuk')
    if (!auth.isPenerima) return navigateTo('/forbidden')
    return
  }

  // --- Staff protected routes ---
  // Forbidden page is accessible to anyone authenticated
  if (to.path === '/forbidden') return

  // Require auth for everything else
  if (!auth.isAuthenticated) return navigateTo('/login')

  // Penerima trying to access staff area
  if (auth.isPenerima) return navigateTo('/forbidden')

  // Role-based guards
  const roleMap: Record<string, string[]> = {
    '/audit': ['admin'],
    '/users': ['admin'],
    '/users/baru': ['admin'],
  }

  // Check prefix-based role restrictions
  const adminOnlyPrefixes = ['/users']
  for (const prefix of adminOnlyPrefixes) {
    if (to.path.startsWith(prefix) && !auth.hasRole('admin')) {
      return navigateTo('/forbidden')
    }
  }

  // Viewer cannot write (baru / edit)
  const writeRoutes = ['/baru', '/edit']
  const isWriteRoute = writeRoutes.some((r) => to.path.includes(r))
  if (isWriteRoute && auth.hasRole('viewer')) {
    return navigateTo('/forbidden')
  }
})
