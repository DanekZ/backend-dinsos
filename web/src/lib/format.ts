const rupiahFormatter = new Intl.NumberFormat('id-ID', {
  style: 'currency',
  currency: 'IDR',
  minimumFractionDigits: 0,
  maximumFractionDigits: 0,
})

/** Format a number as Rupiah, e.g. 1500000 -> "Rp 1.500.000". */
export function rupiah(n: number): string {
  if (n === null || n === undefined || Number.isNaN(n)) return 'Rp 0'
  // Intl uses "Rp 1.500.000"; normalise the separator to a plain space.
  return rupiahFormatter.format(n).replace(/ /g, ' ')
}

const tanggalFormatter = new Intl.DateTimeFormat('id-ID', {
  day: '2-digit',
  month: 'short',
  year: 'numeric',
})

/** Format a date as "dd MMM yyyy" (id-ID), e.g. "15 Jan 2026". Empty -> "-". */
export function tanggal(d: string | Date | null | undefined): string {
  if (!d) return '-'
  const date = d instanceof Date ? d : new Date(d)
  if (Number.isNaN(date.getTime())) return '-'
  return tanggalFormatter.format(date).replace(/\./g, '')
}

/** Map a role key to its Bahasa Indonesia display label. */
export const roleLabel = (role: string): string =>
  ({ admin: 'Administrator', operator: 'Operator', viewer: 'Pemantau' })[role] ?? role

export const statusLabel: Record<string, string> = {
  disalurkan: 'Disalurkan',
  pending: 'Menunggu',
  gagal: 'Gagal',
  dibatalkan: 'Dibatalkan',
}

export const jenisBansosLabel: Record<string, string> = {
  pkh: 'PKH',
  bpnt: 'BPNT',
  blt: 'BLT',
  pbi_jk: 'PBI JK',
  aspdb: 'ASPDB',
  daerah: 'Bantuan Daerah',
}

export const sumberDanaLabel: Record<string, string> = {
  apbn: 'APBN',
  apbd_prov: 'APBD Provinsi',
  apbd_kota: 'APBD Kota',
}

export const jenisKelaminLabel: Record<string, string> = {
  L: 'Laki-laki',
  P: 'Perempuan',
}

export const disabilityJenisLabel: Record<string, string> = {
  netra: 'Disabilitas Netra',
  rungu: 'Disabilitas Rungu',
  wicara: 'Disabilitas Wicara',
  fisik: 'Disabilitas Fisik',
  mental: 'Disabilitas Mental',
  intelektual: 'Disabilitas Intelektual',
  ganda: 'Disabilitas Ganda',
}
