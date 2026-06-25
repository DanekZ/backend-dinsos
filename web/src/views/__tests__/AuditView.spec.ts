import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import AuditView from '../AuditView.vue'

vi.mock('@/lib/api', () => ({
  TOKEN_KEY: 'dinsos_token',
  api: { get: vi.fn() },
}))

import { api } from '@/lib/api'

const mockedGet = vi.mocked(api.get)

function makePage(overrides: Partial<Record<string, unknown>> = {}) {
  return {
    data: {
      data: [
        {
          id: 901,
          actor_sub: 'sub-zeta-001',
          actor_nik: '9999000011112222',
          action: 'update',
          entity: 'household',
          entity_id: 4242,
          before_json: { desil: 3, alamat: 'Jl. Contoh Lama 1' },
          after_json: { desil: 5, alamat: 'Jl. Contoh Baru 2' },
          ip: '10.20.30.40',
          created_at: '2026-06-20T08:15:00.000000Z',
        },
        {
          id: 902,
          actor_sub: 'sub-omega-002',
          actor_nik: null,
          action: 'create',
          entity: 'bansos_program',
          entity_id: 7,
          before_json: null,
          after_json: { nama: 'Program Uji ZZ' },
          ip: '10.20.30.41',
          created_at: '2026-06-19T11:00:00.000000Z',
        },
      ],
      meta: { current_page: 1, last_page: 3, from: 1, to: 2, total: 6, per_page: 2 },
      ...overrides,
    },
  }
}

describe('AuditView', () => {
  beforeEach(() => {
    mockedGet.mockReset()
    mockedGet.mockResolvedValue(makePage())
  })

  function mountView() {
    return mount(AuditView, {
      global: {
        stubs: {
          DataTable: {
            name: 'DataTable',
            props: ['columns', 'rows', 'loading', 'emptyText'],
            template: `
              <table><tbody>
                <tr v-for="(row, i) in rows" :key="i" class="data-row">
                  <td v-for="col in columns" :key="col.key">
                    {{ col.format ? col.format(row[col.key], row) : row[col.key] }}
                  </td>
                  <td><slot name="actions" :row="row" /></td>
                </tr>
              </tbody></table>`,
          },
          Pagination: {
            name: 'Pagination',
            props: ['meta'],
            template: `<button class="next-page" @click="$emit('change', meta.current_page + 1)">next</button>`,
            emits: ['change'],
          },
        },
      },
    })
  }

  it('fetches and renders audit rows on mount', async () => {
    const wrapper = mountView()
    await flushPromises()
    expect(mockedGet).toHaveBeenCalledWith('/staff/audit', { params: { page: 1 } })
    expect(wrapper.findAll('.data-row')).toHaveLength(2)
    // actor_sub rendered raw (no format callback)
    expect(wrapper.text()).toContain('sub-zeta-001')
    // entity format callback: 'household' -> 'Wilayah/KK'
    expect(wrapper.text()).toContain('Wilayah/KK')
    // action format callback: 'update' -> 'Ubah'
    expect(wrapper.text()).toContain('Ubah')
    // action format callback: 'create' -> 'Tambah'
    expect(wrapper.text()).toContain('Tambah')
    // created_at format callback: ISO timestamp -> formatted date (not raw ISO string)
    expect(wrapper.text()).not.toContain('2026-06-20T08:15:00.000000Z')
    expect(wrapper.text()).toContain('2026') // year appears in formatted date
  })

  it('applies the entity filter and refetches with the param', async () => {
    const wrapper = mountView()
    await flushPromises()
    mockedGet.mockClear()

    await wrapper.find('select[data-test="filter-entity"]').setValue('household')
    await wrapper.find('form[data-test="filter-form"]').trigger('submit.prevent')
    await flushPromises()

    expect(mockedGet).toHaveBeenCalledWith('/staff/audit', {
      params: { page: 1, entity: 'household' },
    })
  })

  it('expands a row to show before/after JSON', async () => {
    const wrapper = mountView()
    await flushPromises()

    expect(wrapper.find('[data-test="detail-901"]').exists()).toBe(false)
    await wrapper.find('[data-test="expand-901"]').trigger('click')

    const detail = wrapper.find('[data-test="detail-901"]')
    expect(detail.exists()).toBe(true)
    expect(detail.text()).toContain('Jl. Contoh Lama 1')
    expect(detail.text()).toContain('Jl. Contoh Baru 2')
    expect(detail.text()).toContain('Sebelum')
    expect(detail.text()).toContain('Sesudah')
  })

  it('paginates: clicking next refetches with the new page', async () => {
    const wrapper = mountView()
    await flushPromises()
    mockedGet.mockClear()

    await wrapper.find('.next-page').trigger('click')
    await flushPromises()

    expect(mockedGet).toHaveBeenCalledWith('/staff/audit', { params: { page: 2 } })
  })
})
