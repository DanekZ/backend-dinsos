import { describe, it, expect, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import RoleGate from '../RoleGate.vue'
import { useAuthStore } from '@/stores/auth'

describe('RoleGate', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
  })

  it('menampilkan slot jika role diizinkan', () => {
    const auth = useAuthStore()
    auth.user = { id: 1, nama: 'Petugas Uji', email: 'uji@example.test', role: 'admin' }
    const wrapper = mount(RoleGate, {
      props: { roles: ['admin', 'operator'] },
      slots: { default: '<button class="write">Tambah</button>' },
    })
    expect(wrapper.find('button.write').exists()).toBe(true)
  })

  it('menyembunyikan slot jika role tidak diizinkan', () => {
    const auth = useAuthStore()
    auth.user = { id: 2, nama: 'Pengamat Uji', email: 'view@example.test', role: 'viewer' }
    const wrapper = mount(RoleGate, {
      props: { roles: ['admin', 'operator'] },
      slots: { default: '<button class="write">Tambah</button>' },
    })
    expect(wrapper.find('button.write').exists()).toBe(false)
  })
})
