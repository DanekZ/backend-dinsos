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

  it('merender slot cell-<key> jika disediakan, menggantikan nilai default', () => {
    const rows = [{ nama: 'Asli', desil: 5, dana: 999 }]
    const wrapper = mount(DataTable, {
      props: { columns, rows },
      slots: { 'cell-nama': '<span class="custom-cell">Diubah</span>' },
    })
    expect(wrapper.find('span.custom-cell').exists()).toBe(true)
    expect(wrapper.find('span.custom-cell').text()).toBe('Diubah')
  })

  it('slot cell-<key> menerima row dan value sebagai props scoped', () => {
    const rows = [{ nama: 'Scoped Test', desil: 3, dana: 500 }]
    const wrapper = mount(DataTable, {
      props: { columns, rows },
      slots: {
        'cell-desil': `<template #cell-desil="{ row, value }"><span class="scoped">{{ row.nama }}-{{ value }}</span></template>`,
      },
    })
    expect(wrapper.find('span.scoped').text()).toBe('Scoped Test-3')
  })

  it('merender slot empty jika disediakan saat rows kosong', () => {
    const wrapper = mount(DataTable, {
      props: { columns, rows: [] },
      slots: { empty: '<span class="custom-empty">Data kosong kustom</span>' },
    })
    expect(wrapper.find('span.custom-empty').exists()).toBe(true)
    expect(wrapper.find('span.custom-empty').text()).toBe('Data kosong kustom')
  })
})
