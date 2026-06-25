import { describe, it, expect, vi, afterEach } from 'vitest'
import { mount } from '@vue/test-utils'
import ToastHost from '../ToastHost.vue'
import { useToast } from '@/composables/useToast'

// Use real timers replacement so we can control auto-dismiss
vi.useFakeTimers()

afterEach(() => {
  // Clear any lingering toasts between tests
  const { toasts, dismiss } = useToast()
  toasts.value.forEach((t) => dismiss(t.id))
  vi.clearAllTimers()
})

describe('ToastHost', () => {
  it('menampilkan toast success saat toast.success dipanggil', async () => {
    const wrapper = mount(ToastHost)
    const toast = useToast()

    toast.success('Operasi berhasil.')
    await wrapper.vm.$nextTick()

    expect(wrapper.text()).toContain('Operasi berhasil.')
    expect(wrapper.find('[role="status"]').exists()).toBe(true)
  })

  it('menampilkan toast error saat toast.error dipanggil', async () => {
    const wrapper = mount(ToastHost)
    const toast = useToast()

    toast.error('Terjadi kesalahan.')
    await wrapper.vm.$nextTick()

    const status = wrapper.find('[role="status"]')
    expect(status.exists()).toBe(true)
    expect(status.text()).toContain('Terjadi kesalahan.')
  })

  it('menghilangkan toast setelah dismiss', async () => {
    const wrapper = mount(ToastHost)
    const toast = useToast()

    toast.success('Akan dihapus.')
    await wrapper.vm.$nextTick()
    expect(wrapper.findAll('[role="status"]')).toHaveLength(1)

    const closeBtn = wrapper.find('button[aria-label="Tutup notifikasi"]')
    await closeBtn.trigger('click')
    await wrapper.vm.$nextTick()

    expect(wrapper.findAll('[role="status"]')).toHaveLength(0)
  })
})
