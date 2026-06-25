import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { ref } from 'vue'

const create = vi.fn()
const update = vi.fn()
const find = vi.fn()
const errors = ref({} as Record<string, string[]>)

vi.mock('@/composables/useCrud', () => ({
  useCrud: () => ({
    items: { value: [] },
    meta: { value: {} },
    loading: { value: false },
    errors,
    fetchList: vi.fn(),
    find,
    create,
    update,
    remove: vi.fn(),
  }),
}))

vi.mock('@/lib/api', () => ({
  TOKEN_KEY: 'dinsos_token',
  api: {
    get: vi.fn().mockResolvedValue({
      data: { data: [{ id: 3, no_kk: '1122334455667788', kelurahan: { id: 1, nama: 'Kelurahan Uji' } }] },
    }),
  },
}))

const push = vi.fn()
vi.mock('vue-router', () => ({
  useRouter: () => ({ push }),
  useRoute: () => ({ params: {} }),
}))

import IndividualFormView from '../IndividualFormView.vue'

function makeWrapper() {
  return mount(IndividualFormView, {
    global: {
      stubs: {
        FormField: {
          name: 'FormField',
          props: ['label', 'name', 'errors'],
          template: '<div class="ff" :data-name="name"><label>{{ label }}</label><slot /><p v-if="errors && errors.length" class="ff-err">{{ errors[0] }}</p></div>',
        },
        AppButton: { name: 'AppButton', props: ['variant', 'type', 'loading'], template: '<button :type="type"><slot /></button>' },
      },
    },
  })
}

describe('IndividualFormView', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    create.mockReset()
    update.mockReset()
    find.mockReset()
    push.mockReset()
    errors.value = {}
  })

  it('menambah dan menghapus baris disabilitas', async () => {
    const wrapper = makeWrapper()
    await flushPromises()
    expect(wrapper.findAll('[data-test="disability-row"]')).toHaveLength(0)
    await wrapper.get('[data-test="add-disability"]').trigger('click')
    expect(wrapper.findAll('[data-test="disability-row"]')).toHaveLength(1)
    await wrapper.get('[data-test="add-disability"]').trigger('click')
    expect(wrapper.findAll('[data-test="disability-row"]')).toHaveLength(2)
    await wrapper.get('[data-test="remove-disability-0"]').trigger('click')
    expect(wrapper.findAll('[data-test="disability-row"]')).toHaveLength(1)
  })

  it('mengirim payload dengan array disabilities saat submit', async () => {
    create.mockResolvedValue({ id: 1 })
    const wrapper = makeWrapper()
    await flushPromises()

    await wrapper.get('[data-test="nik"]').setValue('1234567890123456')
    await wrapper.get('[data-test="nama"]').setValue('Tester Form')
    await wrapper.get('[data-test="tgl_lahir"]').setValue('1990-05-17')
    await wrapper.get('[data-test="jenis_kelamin"]').setValue('L')
    await wrapper.get('[data-test="household_id"]').setValue('3')

    await wrapper.get('[data-test="add-disability"]').trigger('click')
    await wrapper.get('[data-test="dis-jenis-0"]').setValue('netra')
    await wrapper.get('[data-test="dis-tingkat-0"]').setValue('berat')
    await wrapper.get('[data-test="dis-keterangan-0"]').setValue('Catatan uji')

    await wrapper.get('[data-test="form"]').trigger('submit.prevent')
    await flushPromises()

    expect(create).toHaveBeenCalledTimes(1)
    const payload = create.mock.calls[0]![0]
    expect(payload).toMatchObject({
      nik: '1234567890123456',
      nama: 'Tester Form',
      tgl_lahir: '1990-05-17',
      jenis_kelamin: 'L',
      household_id: '3',
    })
    expect(payload.disabilities).toEqual([
      { jenis: 'netra', tingkat: 'berat', keterangan: 'Catatan uji' },
    ])
  })

  it('menampilkan error 422 nik duplikat secara inline', async () => {
    create.mockImplementation(async () => {
      errors.value = { nik: ['NIK sudah terdaftar.'] }
      throw { response: { status: 422 } }
    })
    const wrapper = makeWrapper()
    await flushPromises()

    await wrapper.get('[data-test="nik"]').setValue('1234567890123456')
    await wrapper.get('[data-test="nama"]').setValue('Tester Form')
    await wrapper.get('[data-test="tgl_lahir"]').setValue('1990-05-17')
    await wrapper.get('[data-test="jenis_kelamin"]').setValue('L')
    await wrapper.get('[data-test="household_id"]').setValue('3')

    await wrapper.get('[data-test="form"]').trigger('submit.prevent')
    await flushPromises()

    const nikField = wrapper.get('[data-name="nik"]')
    expect(nikField.text()).toContain('NIK sudah terdaftar.')
    expect(push).not.toHaveBeenCalled()
  })
})
