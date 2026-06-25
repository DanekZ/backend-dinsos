import { describe, it, expect } from 'vitest'
import { rupiah, tanggal, disabilityJenisLabel } from '../format'

describe('rupiah', () => {
  it('memformat angka menjadi Rupiah id-ID', () => {
    expect(rupiah(1500000)).toBe('Rp 1.500.000')
  })
  it('mengembalikan Rp 0 untuk null/undefined', () => {
    expect(rupiah(null)).toBe('Rp 0')
    expect(rupiah(undefined)).toBe('Rp 0')
  })
})

describe('tanggal', () => {
  it('memformat string ISO menjadi dd MMM yyyy id-ID', () => {
    expect(tanggal('2026-01-05')).toBe('05 Jan 2026')
  })
  it('mengembalikan tanda hubung untuk nilai kosong', () => {
    expect(tanggal(null)).toBe('-')
    expect(tanggal(undefined)).toBe('-')
  })
})

describe('disabilityJenisLabel', () => {
  it('memetakan jenis disabilitas ke label Bahasa', () => {
    expect(disabilityJenisLabel('fisik')).toBe('Fisik')
    expect(disabilityJenisLabel('netra')).toBe('Netra (Penglihatan)')
  })
  it('mengembalikan key apa adanya bila tidak dikenal', () => {
    expect(disabilityJenisLabel('xyz')).toBe('xyz')
  })
})
