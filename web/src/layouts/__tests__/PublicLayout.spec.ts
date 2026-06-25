import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import PublicLayout from '../PublicLayout.vue'

const RouterLinkStub = {
  name: 'RouterLink',
  props: ['to'],
  template: '<a :href="to"><slot /></a>',
}

function mountLayout() {
  return mount(PublicLayout, {
    global: {
      stubs: {
        RouterView: { template: '<div data-test="router-outlet" />' },
        RouterLink: RouterLinkStub,
      },
    },
  })
}

describe('PublicLayout', () => {
  it('menampilkan judul portal publik', () => {
    const wrapper = mountLayout()
    expect(wrapper.get('[data-test="public-title"]').text()).toContain(
      'Transparansi Bansos — DinSos Bontang',
    )
  })

  it('menyediakan tautan navigasi publik', () => {
    const wrapper = mountLayout()
    const hrefs = wrapper.findAll('[data-test="public-nav"] a').map((a) => a.attributes('href'))
    expect(hrefs).toContain('/')
    expect(hrefs).toContain('/data-penerima')
  })

  it('menyediakan tombol masuk / cek status ke /masuk', () => {
    const wrapper = mountLayout()
    const masuk = wrapper.get('[data-test="public-masuk"]')
    expect(masuk.attributes('href')).toBe('/masuk')
    expect(masuk.text()).toContain('Masuk')
  })

  it('merender outlet RouterView untuk halaman publik', () => {
    const wrapper = mountLayout()
    expect(wrapper.find('[data-test="router-outlet"]').exists()).toBe(true)
  })

  it('menampilkan footer Dinas Sosial Kota Bontang', () => {
    const wrapper = mountLayout()
    expect(wrapper.get('[data-test="public-footer"]').text()).toContain('Dinas Sosial Kota Bontang')
  })
})
