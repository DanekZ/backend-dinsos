import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import { createPinia, setActivePinia } from 'pinia'

const apiGet = vi.hoisted(() => vi.fn())

vi.mock('@/lib/api', () => ({
  TOKEN_KEY: 'dinsos_token',
  api: { get: apiGet, post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}))

const create = vi.fn()
const update = vi.fn()
const find = vi.fn()
const errors = ref({} as Record<string, string[]>)

vi.mock('@/composables/useCrud', () => ({
  useCrud: () => ({
    items: ref([]),
    meta: ref({}),
    loading: ref(false),
    errors,
    fetchList: vi.fn(),
    find,
    create,
    update,
    remove: vi.fn(),
  }),
}))

const push = vi.fn()
const routeParams = { value: {} as Record<string, string> }

vi.mock('vue-router', () => ({
  useRouter: () => ({ push }),
  useRoute: () => ({ params: routeParams.value }),
}))

const successToast = vi.fn()
vi.mock('@/composables/useToast', () => ({
  useToast: () => ({ success: successToast, error: vi.fn() }),
}))

import HouseholdFormView from '../HouseholdFormView.vue'

const kelurahanRows = [
  { id: 7, nama: 'Kelurahan Uji A' },
  { id: 8, nama: 'Kelurahan Uji B' },
]

function factory() {
  const pinia = createPinia()
  setActivePinia(pinia)
  return mount(HouseholdFormView, {
    global: {
      plugins: [pinia],
      stubs: { RouterLink: { template: '<a><slot /></a>' } },
    },
  })
}

describe('HouseholdFormView', () => {
  beforeEach(() => {
    create.mockReset()
    update.mockReset()
    find.mockReset()
    push.mockReset()
    successToast.mockReset()
    errors.value = {}
    routeParams.value = {}
    apiGet.mockResolvedValue({ data: { data: kelurahanRows } })
  })

  it('mengirim payload ke create saat submit (mode tambah)', async () => {
    create.mockResolvedValue({ id: 1 })
    const wrapper = factory()
    await flushPromises()
    await wrapper.get('[data-test="field-no_kk"]').setValue('6471000000000099')
    await wrapper.get('[data-test="field-kelurahan_id"]').setValue('7')
    await wrapper.get('[data-test="field-alamat"]').setValue('Jl. Uji Submit No. 9')
    await wrapper.get('[data-test="field-desil"]').setValue('4')
    await wrapper.get('form').trigger('submit.prevent')
    await flushPromises()
    expect(create).toHaveBeenCalledWith({
      no_kk: '6471000000000099',
      kelurahan_id: 7,
      alamat: 'Jl. Uji Submit No. 9',
      desil: 4,
    })
    expect(successToast).toHaveBeenCalled()
    expect(push).toHaveBeenCalledWith({ name: 'households.list' })
  })

  it('menampilkan error field dari respons 422', async () => {
    create.mockRejectedValue({ response: { status: 422 } })
    errors.value = { no_kk: ['No. KK sudah terdaftar.'] }
    const wrapper = factory()
    await flushPromises()
    await wrapper.get('[data-test="field-no_kk"]').setValue('6471000000000099')
    await wrapper.get('[data-test="field-kelurahan_id"]').setValue('7')
    await wrapper.get('[data-test="field-alamat"]').setValue('Jl. Uji')
    await wrapper.get('[data-test="field-desil"]').setValue('4')
    await wrapper.get('form').trigger('submit.prevent')
    await flushPromises()
    expect(wrapper.text()).toContain('No. KK sudah terdaftar.')
    expect(push).not.toHaveBeenCalled()
  })

  it('memuat data saat mode ubah dan memanggil update', async () => {
    routeParams.value = { id: '55' }
    find.mockResolvedValue({
      id: 55,
      no_kk: '6471000000000055',
      kelurahan_id: 8,
      alamat: 'Jl. Uji Lama No. 5',
      desil: 6,
    })
    update.mockResolvedValue({ id: 55 })
    const wrapper = factory()
    await flushPromises()
    expect(find).toHaveBeenCalledWith('55')
    expect((wrapper.get('[data-test="field-alamat"]').element as HTMLInputElement).value).toBe('Jl. Uji Lama No. 5')
    await wrapper.get('form').trigger('submit.prevent')
    await flushPromises()
    expect(update).toHaveBeenCalledWith('55', {
      no_kk: '6471000000000055',
      kelurahan_id: 8,
      alamat: 'Jl. Uji Lama No. 5',
      desil: 6,
    })
  })
})
