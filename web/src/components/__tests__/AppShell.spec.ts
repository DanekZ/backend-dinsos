import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import AppShell from '@/components/AppShell.vue'

describe('AppShell', () => {
  it('menampilkan judul aplikasi DinSos Bontang', () => {
    const wrapper = mount(AppShell)
    expect(wrapper.text()).toContain('DinSos Bontang')
  })

  it('menampilkan teks bahwa aplikasi sedang disiapkan', () => {
    const wrapper = mount(AppShell)
    expect(wrapper.find('[data-testid="app-shell-status"]').text()).toContain(
      'Aplikasi sedang disiapkan',
    )
  })
})
