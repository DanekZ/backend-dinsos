import { describe, it, expect } from 'vitest'
import {
  rupiah,
  tanggal,
  roleLabel,
  statusLabel,
  jenisBansosLabel,
  disabilityJenisLabel,
  sumberDanaLabel,
  jenisKelaminLabel,
} from './format'

describe('format helpers', () => {
  it('formats integers as Rupiah (id-ID)', () => {
    expect(rupiah(1500000)).toBe('Rp 1.500.000')
    expect(rupiah(0)).toBe('Rp 0')
  })

  it('formats dates as dd MMM yyyy (id-ID)', () => {
    expect(tanggal('2026-01-15')).toBe('15 Jan 2026')
  })

  it('returns dash for empty date', () => {
    expect(tanggal(null)).toBe('-')
  })

  it('maps enum values to Bahasa labels', () => {
    expect(roleLabel('admin')).toBe('Administrator')
    expect(roleLabel('operator')).toBe('Operator')
    expect(roleLabel('viewer')).toBe('Pemantau')
    expect(statusLabel.disalurkan).toBe('Disalurkan')
    expect(jenisBansosLabel.pkh).toBe('Program Keluarga Harapan (PKH)')
    expect(disabilityJenisLabel('netra')).toBe('Netra (Penglihatan)')
    expect(sumberDanaLabel.apbn).toBe('APBN')
    expect(jenisKelaminLabel.L).toBe('Laki-laki')
  })
})
