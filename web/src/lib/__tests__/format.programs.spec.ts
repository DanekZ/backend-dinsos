import { describe, it, expect } from 'vitest'
import { jenisBansosLabel, sumberDanaLabel } from '../format'

describe('label maps program bansos', () => {
  it('memetakan jenis bansos ke label Bahasa Indonesia', () => {
    expect(jenisBansosLabel.pkh).toBe('Program Keluarga Harapan (PKH)')
    expect(jenisBansosLabel.bpnt).toBe('Bantuan Pangan Non-Tunai (BPNT)')
    expect(jenisBansosLabel.blt).toBe('Bantuan Langsung Tunai (BLT)')
    expect(jenisBansosLabel.pbi_jk).toBe('Penerima Bantuan Iuran JK (PBI-JK)')
    expect(jenisBansosLabel.aspdb).toBe('Asistensi Sosial Penyandang Disabilitas (ASPDB)')
    expect(jenisBansosLabel.daerah).toBe('Bantuan Daerah')
  })

  it('memetakan sumber dana ke label Bahasa Indonesia', () => {
    expect(sumberDanaLabel.apbn).toBe('APBN')
    expect(sumberDanaLabel.apbd_prov).toBe('APBD Provinsi')
    expect(sumberDanaLabel.apbd_kota).toBe('APBD Kota')
  })
})
