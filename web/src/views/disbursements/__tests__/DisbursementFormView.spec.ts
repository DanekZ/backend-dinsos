import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import DisbursementFormView from '../DisbursementFormView.vue'

const createMock = vi.fn()
const errorsRef = { value: {} as Record<string, string[]> }

vi.mock('@/composables/useCrud', () => ({
  useCrud: () => ({
    items: { value: [] },
    meta: { value: null },
    loading: { value: false },
    errors: errorsRef,
    fetchList: vi.fn(),
    find: vi.fn(),
    create: createMock,
    update: vi.fn(),
    remove: vi.fn(),
  }),
}))

vi.mock('@/lib/api', () => ({
  api: {
    get: vi.fn((url: string) => {
      if (url === '/staff/bansos-programs') {
        return Promise.resolve({ data: { data: [{ id: 7, nama: 'Program Uji' }] } })
      }
      if (url === '/staff/individuals') {
        return Promise.resolve({ data: { data: [{ id: 3, nik: '9999000011112222', nama: 'INDIVIDU UJI' }] } })
      }
      if (url === '/staff/households') {
        return Promise.resolve({ data: { data: [{ id: 5, no_kk: '8888000011112222' }] } })
      }
      return Promise.resolve({ data: { data: [] } })
    }),
  },
}))

const push = vi.fn()
vi.mock('vue-router', () => ({
  useRouter: () => ({ push }),
  useRoute: () => ({ params: {} }),
}))

const stubs = { RouterLink: { template: '<a><slot /></a>' } }

describe('DisbursementFormView', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    createMock.mockReset()
    errorsRef.value = {}
    push.mockReset()
  })

  it('menampilkan error bila tidak ada penerima yang dipilih', async () => {
    const wrapper = mount(DisbursementFormView, { global: { stubs } })
    await flushPromises()
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()
    expect(wrapper.text()).toContain('Pilih minimal satu penerima')
    expect(createMock).not.toHaveBeenCalled()
  })

  it('mengirim payload dengan penerima individu', async () => {
    createMock.mockResolvedValue({ id: 99 })
    const wrapper = mount(DisbursementFormView, { global: { stubs } })
    await flushPromises()
    await wrapper.find('[data-test="field-program"]').setValue('7')
    await wrapper.find('[data-test="field-individual"]').setValue('3')
    await wrapper.find('[data-test="field-periode"]').setValue('2026-02')
    await wrapper.find('[data-test="field-nominal"]').setValue('600000')
    await wrapper.find('[data-test="field-status"]').setValue('pending')
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()
    expect(createMock).toHaveBeenCalledWith(
      expect.objectContaining({
        program_id: 7,
        individual_id: 3,
        household_id: null,
        periode: '2026-02',
        nominal: 600000,
        status: 'pending',
      }),
    )
    expect(push).toHaveBeenCalledWith({ name: 'disbursements.list' })
  })

  it('menampilkan error 422 dari server di bawah field', async () => {
    errorsRef.value = { nominal: ['Nominal tidak valid.'] }
    createMock.mockRejectedValue({ response: { status: 422 } })
    const wrapper = mount(DisbursementFormView, { global: { stubs } })
    await flushPromises()
    await wrapper.find('[data-test="field-program"]').setValue('7')
    await wrapper.find('[data-test="recipient-keluarga"]').setValue()
    await wrapper.find('[data-test="field-household"]').setValue('5')
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()
    expect(wrapper.text()).toContain('Nominal tidak valid.')
  })
})
