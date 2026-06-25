import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import Pagination from '../Pagination.vue'

const meta = { current_page: 2, last_page: 5, total: 47, from: 11, to: 20 }

describe('Pagination', () => {
  it('menampilkan rentang "Menampilkan X–Y dari Z"', () => {
    const wrapper = mount(Pagination, { props: { meta } })
    expect(wrapper.text()).toContain('Menampilkan 11–20 dari 47')
  })

  it('emit change dengan halaman berikutnya', async () => {
    const wrapper = mount(Pagination, { props: { meta } })
    await wrapper.find('[data-test="next"]').trigger('click')
    expect(wrapper.emitted('change')).toBeTruthy()
    expect(wrapper.emitted('change')![0]).toEqual([3])
  })

  it('emit change dengan halaman sebelumnya', async () => {
    const wrapper = mount(Pagination, { props: { meta } })
    await wrapper.find('[data-test="prev"]').trigger('click')
    expect(wrapper.emitted('change')![0]).toEqual([1])
  })

  it('menonaktifkan tombol prev di halaman pertama', () => {
    const wrapper = mount(Pagination, {
      props: { meta: { current_page: 1, last_page: 3, total: 25, from: 1, to: 10 } },
    })
    expect((wrapper.find('[data-test="prev"]').element as HTMLButtonElement).disabled).toBe(true)
  })

  it('menonaktifkan tombol next di halaman terakhir', () => {
    const wrapper = mount(Pagination, {
      props: { meta: { current_page: 3, last_page: 3, total: 25, from: 21, to: 25 } },
    })
    expect((wrapper.find('[data-test="next"]').element as HTMLButtonElement).disabled).toBe(true)
  })
})
