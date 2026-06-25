import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'

const { create, update, find, errors, loading, push, routeRef, success, error, apiGet } =
  vi.hoisted(() => {
    const errors = { value: {} as Record<string, string[]> }
    const loading = { value: false }
    const routeRef = { params: {} as Record<string, string> }
    return {
      create: vi.fn(),
      update: vi.fn(),
      find: vi.fn(),
      errors,
      loading,
      push: vi.fn(),
      routeRef,
      success: vi.fn(),
      error: vi.fn(),
      apiGet: vi.fn(),
    }
  })

vi.mock('@/composables/useCrud', () => ({
  useCrud: () => ({ create, update, find, errors, loading, items: { value: [] }, meta: { value: {} } }),
}))

vi.mock('vue-router', () => ({
  useRouter: () => ({ push }),
  useRoute: () => routeRef,
  RouterLink: { template: '<a><slot /></a>' },
}))

vi.mock('@/composables/useToast', () => ({
  useToast: () => ({ success, error }),
}))

vi.mock('@/lib/api', () => ({
  api: { get: apiGet },
}))

import UserFormView from '../UserFormView.vue'

const stubs = { AppLayout: { template: '<div><slot /></div>' } }

function mountForm() {
  return mount(UserFormView, { global: { stubs } })
}

beforeEach(() => {
  vi.clearAllMocks()
  errors.value = {}
  routeRef.params = {}
  apiGet.mockResolvedValue({ data: { data: [{ id: 3, nama: 'Kelurahan Bontang Baru' }] } })
})

describe('UserFormView (mode buat)', () => {
  it('mengirim payload tanpa field password bila kosong', async () => {
    create.mockResolvedValue({ id: 9 })
    const wrapper = mountForm()
    await flushPromises()

    await wrapper.get('[data-test="nama"]').setValue('Operator Baru')
    await wrapper.get('[data-test="email"]').setValue('opbaru@dinsos.test')
    await wrapper.get('[data-test="role"]').setValue('operator')
    await wrapper.get('form').trigger('submit.prevent')
    await flushPromises()

    expect(create).toHaveBeenCalledTimes(1)
    const payload = create.mock.calls[0]![0]
    expect(payload).toMatchObject({
      nama: 'Operator Baru',
      email: 'opbaru@dinsos.test',
      role: 'operator',
      aktif: true,
    })
    expect('password' in payload).toBe(false)
    expect(success).toHaveBeenCalled()
    expect(push).toHaveBeenCalledWith('/users')
  })

  it('menyertakan password bila diisi', async () => {
    create.mockResolvedValue({ id: 9 })
    const wrapper = mountForm()
    await flushPromises()

    await wrapper.get('[data-test="nama"]').setValue('Admin Dua')
    await wrapper.get('[data-test="email"]').setValue('admin2@dinsos.test')
    await wrapper.get('[data-test="role"]').setValue('admin')
    await wrapper.get('[data-test="password"]').setValue('rahasia123')
    await wrapper.get('form').trigger('submit.prevent')
    await flushPromises()

    const payload = create.mock.calls[0]![0]
    expect(payload.password).toBe('rahasia123')
  })

  it('menampilkan opsi peran admin/operator/viewer', async () => {
    const wrapper = mountForm()
    await flushPromises()
    const options = wrapper.get('[data-test="role"]').findAll('option').map((o) => o.element.value)
    expect(options).toEqual(['admin', 'operator', 'viewer'])
  })

  it('menampilkan error 422 inline di field', async () => {
    create.mockRejectedValue({ response: { status: 422 } })
    errors.value = { email: ['Email sudah digunakan.'] }
    const wrapper = mountForm()
    await flushPromises()

    await wrapper.get('[data-test="nama"]').setValue('Operator X')
    await wrapper.get('[data-test="email"]').setValue('dup@dinsos.test')
    await wrapper.get('[data-test="role"]').setValue('operator')
    await wrapper.get('form').trigger('submit.prevent')
    await flushPromises()

    expect(wrapper.text()).toContain('Email sudah digunakan.')
    expect(push).not.toHaveBeenCalled()
  })
})

describe('UserFormView (mode ubah)', () => {
  it('memuat data dan memanggil update', async () => {
    routeRef.params = { id: '5' }
    find.mockResolvedValue({
      id: 5,
      nama: 'Viewer Lama',
      email: 'viewer@dinsos.test',
      role: 'viewer',
      aktif: false,
      kelurahan_scope_id: 3,
    })
    update.mockResolvedValue({ id: 5 })
    const wrapper = mountForm()
    await flushPromises()

    expect(find).toHaveBeenCalledWith('5')
    expect((wrapper.get('[data-test="nama"]').element as HTMLInputElement).value).toBe('Viewer Lama')

    await wrapper.get('[data-test="nama"]').setValue('Viewer Baru')
    await wrapper.get('form').trigger('submit.prevent')
    await flushPromises()

    expect(update).toHaveBeenCalledTimes(1)
    expect(update.mock.calls[0]![0]).toBe('5')
    expect(update.mock.calls[0]![1]).toMatchObject({ nama: 'Viewer Baru', role: 'viewer' })
  })
})
