import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { ref } from 'vue'

const fetchList = vi.fn()
const items = ref([] as any[])
const meta = ref({ current_page: 1, last_page: 1, per_page: 15, total: 0, from: 0, to: 0 })
const loading = ref(false)

vi.mock('@/composables/useCrud', () => ({
  useCrud: () => ({
    items,
    meta,
    loading,
    errors: ref({}),
    fetchList,
    find: vi.fn(),
    create: vi.fn(),
    update: vi.fn(),
    remove: vi.fn(),
  }),
}))

vi.mock('@/lib/api', () => ({
  TOKEN_KEY: 'dinsos_token',
  api: { get: vi.fn().mockResolvedValue({ data: { data: [] } }) },
}))

vi.mock('vue-router', () => ({
  useRouter: () => ({ push: vi.fn() }),
  RouterLink: { name: 'RouterLink', props: ['to'], template: '<a><slot /></a>' },
}))

import IndividualsListView from '../IndividualsListView.vue'
import { useAuthStore } from '@/stores/auth'

function makeWrapper() {
  return mount(IndividualsListView, {
    global: {
      stubs: {
        DataTable: {
          name: 'DataTable',
          props: ['columns', 'rows', 'loading'],
          template:
            '<table><tbody><tr v-for="r in rows" :key="r.id" class="rowx"><td v-for="c in columns" :key="c.key"><slot :name="`cell-${c.key}`" :row="r">{{ r[c.key] }}</slot></td><td><slot name="actions" :row="r" /></td></tr></tbody></table>',
        },
        Pagination: { name: 'Pagination', props: ['meta'], template: '<div class="pg" />' },
        RoleGate: { name: 'RoleGate', props: ['roles'], template: '<div><slot /></div>' },
        StatusBadge: { name: 'StatusBadge', props: ['tone'], template: '<span class="badge"><slot /></span>' },
        AppButton: { name: 'AppButton', props: ['variant'], template: '<button><slot /></button>' },
        RouterLink: { name: 'RouterLink', props: ['to'], template: '<a><slot /></a>' },
      },
    },
  })
}

describe('IndividualsListView', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.$patch({ user: { id: 1, nama: 'Staf Uji', email: 'staf@uji.test', role: 'admin' }, token: 't' })
    fetchList.mockClear()
    items.value = []
    loading.value = false
  })

  it('memuat daftar individu saat dipasang', async () => {
    makeWrapper()
    await flushPromises()
    expect(fetchList).toHaveBeenCalledTimes(1)
  })

  it('menampilkan baris individu dengan badge difabel', async () => {
    items.value = [
      {
        id: 9,
        nik: '9900112233445566',
        nama: 'Tester Satu',
        jenis_kelamin: 'P',
        is_difabel: true,
        household: { id: 3, no_kk: '1122334455667788', kelurahan: { id: 1, nama: 'Kelurahan Uji' } },
        disabilities: [],
      },
    ]
    const wrapper = makeWrapper()
    await flushPromises()
    expect(wrapper.findAll('.rowx')).toHaveLength(1)
    expect(wrapper.text()).toContain('Tester Satu')
    expect(wrapper.text()).toContain('Difabel')
    // NIK harus dimask: 6 digit pertama + ****** + 4 digit terakhir
    expect(wrapper.text()).toContain('990011******5566')
    expect(wrapper.text()).not.toContain('9900112233445566')
    // no_kk dari household
    expect(wrapper.text()).toContain('1122334455667788')
    // jenis_kelamin harus ditampilkan sebagai label bukan kode
    expect(wrapper.text()).toContain('Perempuan')
    expect(wrapper.text()).not.toContain('"P"')
  })

  it('memfilter berdasarkan is_difabel saat toggle diaktifkan', async () => {
    const wrapper = makeWrapper()
    await flushPromises()
    fetchList.mockClear()
    await wrapper.get('[data-test="filter-difabel"]').setValue(true)
    await flushPromises()
    expect(fetchList).toHaveBeenCalledWith(expect.objectContaining({ is_difabel: 1 }))
  })
})
