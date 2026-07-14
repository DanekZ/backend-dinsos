const rupiahFmt = new Intl.NumberFormat('id-ID', {
  style: 'currency',
  currency: 'IDR',
  minimumFractionDigits: 0,
  maximumFractionDigits: 0,
})

/** Format a number as Rupiah, e.g. 1500000 -> "Rp 1.500.000". null/undefined -> "Rp 0". */
export function rupiah(n: number | null | undefined): string {
  const value = typeof n === 'number' && Number.isFinite(n) ? n : 0
  // Intl uses NBSP between "Rp" and digits; normalise to a plain space.
  return rupiahFmt.format(value).replace(/ /g, ' ')
}

const tanggalFmt = new Intl.DateTimeFormat('id-ID', {
  day: '2-digit',
  month: 'short',
  year: 'numeric',
})

/** Format a date as "dd MMM yyyy" (id-ID), e.g. "05 Jan 2026". Empty -> "-". */
export function tanggal(d: string | Date | null | undefined): string {
  if (d === null || d === undefined || d === '') return '-'
  const date = d instanceof Date ? d : new Date(d)
  if (Number.isNaN(date.getTime())) return '-'
  // id-ID locale may produce dots in month abbreviations; strip them.
  return tanggalFmt.format(date).replace(/\./g, '')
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
  pkh: 'Program Keluarga Harapan (PKH)',
  bpnt: 'Bantuan Pangan Non-Tunai (BPNT)',
  blt: 'Bantuan Langsung Tunai (BLT)',
  pbi_jk: 'Penerima Bantuan Iuran JK (PBI-JK)',
  aspdb: 'Asistensi Sosial Penyandang Disabilitas (ASPDB)',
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

const disabilityJenisMap: Record<string, string> = {
  fisik: 'Fisik',
  netra: 'Netra (Penglihatan)',
  rungu: 'Rungu (Pendengaran)',
  rungu_wicara: 'Rungu-Wicara',
  wicara: 'Wicara',
  mental: 'Mental',
  intelektual: 'Intelektual',
  ganda: 'Ganda',
}

/** Map a disability jenis key to its Bahasa label. Returns key if unknown. */
export function disabilityJenisLabel(key: string): string {
  return disabilityJenisMap[key] ?? key
}

const disabilityTingkatMap: Record<string, string> = {
  ringan: 'Ringan',
  sedang: 'Sedang',
  berat: 'Berat',
}

/** Map a disability tingkat key to its Bahasa label. Returns key if unknown. */
export function disabilityTingkatLabel(key: string): string {
  return disabilityTingkatMap[key] ?? key
}

export function statusLabelOf(key: string): string {
  return statusLabel[key] ?? key
}

const waktuFmt = new Intl.DateTimeFormat('id-ID', {
  hour: '2-digit',
  minute: '2-digit',
  hour12: false,
})

/** Format an ISO timestamp as "dd MMM yyyy HH:mm", e.g. "20 Jun 2026 08:15". Empty/invalid -> "-". */
export function waktuLengkap(d: string | Date | null | undefined): string {
  if (d === null || d === undefined || d === '') return '-'
  const date = d instanceof Date ? d : new Date(d)
  if (Number.isNaN(date.getTime())) return '-'
  return `${tanggal(date)} ${waktuFmt.format(date)}`
}

const actionLabelMap: Record<string, string> = {
  create: 'Tambah',
  update: 'Ubah',
  delete: 'Hapus',
  login: 'Masuk',
  logout: 'Keluar',
  import: 'Impor',
  commit: 'Commit',
}

/** Map an audit action key to its Bahasa Indonesia label. Returns key if unknown. */
export function actionLabel(key: string): string {
  return actionLabelMap[key] ?? key
}

const entityLabelMap: Record<string, string> = {
  household: 'Wilayah/KK',
  individual: 'Individu',
  bansos_program: 'Program Bansos',
  bansos_disbursement: 'Penyaluran Bansos',
  user: 'Pengguna',
  import_batch: 'Batch Impor',
}

/** Map an audit entity key to its Bahasa Indonesia label. Returns key if unknown. */
export function entityLabel(key: string): string {
  return entityLabelMap[key] ?? key
}
