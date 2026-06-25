import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import DataTable from '../DataTable.vue'

const columns = [
  { key: 'nama', label: 'Nama' },
  { key: 'desil', label: 'Desil', align: 'right' as const },
  { key: 'dana', label: 'Dana', format: (v: number) => `Rp ${v}` },
]

describe('DataTable', () => {
  it('merender header dan baris data', () => {
    const rows = [
      { nama: 'Contoh Satu', desil: 3, dana: 1000 },
      { nama: 'Contoh Dua', desil: 7, dana: 2000 },
    ]
    const wrapper = mount(DataTable, { props: { columns, rows } })
    const headers = wrapper.findAll('thead th').map((h) => h.text())
    expect(headers).toContain('Nama')
    expect(headers).toContain('Desil')
    const bodyRows = wrapper.findAll('tbody tr')
    expect(bodyRows).toHaveLength(2)
    expect(wrapper.text()).toContain('Contoh Satu')
    expect(wrapper.text()).toContain('Rp 1000')
  })

  it('menampilkan empty state saat rows kosong dan tidak loading', () => {
    const wrapper = mount(DataTable, {
      props: { columns, rows: [], emptyText: 'Belum ada data penerima.' },
    })
    expect(wrapper.text()).toContain('Belum ada data penerima.')
    expect(wrapper.findAll('tbody tr.data-row')).toHaveLength(0)
  })

  it('menampilkan loading state', () => {
    const wrapper = mount(DataTable, { props: { columns, rows: [], loading: true } })
    expect(wrapper.find('[data-test="table-loading"]').exists()).toBe(true)
  })

  it('merender slot actions per baris', () => {
    const rows = [{ nama: 'Contoh Satu', desil: 1, dana: 1 }]
    const wrapper = mount(DataTable, {
      props: { columns, rows },
      slots: { actions: '<button class="act">Aksi</button>' },
    })
    expect(wrapper.find('button.act').exists()).toBe(true)
  })
})
