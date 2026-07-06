# 12 — Kontrol Operasional UU PDP

> Gate sebelum data nyata. Dokumen ini bukan legal opinion; final harus disetujui DinSos/legal. Rujukan awal: UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi.

## Status

- Teknis dasar sudah ada: enkripsi PII, masking publik, own-data check, audit log.
- Operasional belum selesai: notice final/UI, retensi, audit akses berkala, secret store prod.
- Template bukti operasional: [`evidence-templates/phase06-pdp-operational.md`](evidence-templates/phase06-pdp-operational.md).
- API draft notice tersedia di `GET /api/public/privacy-notice`.
- Binding warga wajib mengirim `privacy_notice_version` yang sama dengan notice aktif.
- API hak subjek tersedia: `POST /api/penerima/data-right-requests` dan review staff di `/api/staff/data-right-requests`.
- Data nyata **tidak boleh** diimpor sebelum blok keputusan di bawah terisi.

## 1. Pemberitahuan privasi

Tampilkan di portal publik dan langkah binding warga. Teks final harus memakai bahasa hukum yang disetujui DinSos.

### Draft teks portal publik

Data pada portal ini ditampilkan untuk transparansi penyaluran bantuan sosial, desil, dan data difabel Kota Bontang. Data publik disamarkan atau diagregasi agar NIK, No.KK, alamat, dan detail individu tidak terbuka.

Untuk fitur cek status warga, sistem memproses data pribadi yang diperlukan untuk mencocokkan identitas penerima dan menampilkan data milik warga tersebut. Dasar pemrosesan, kontak, dan alur hak subjek data mengikuti kebijakan DinSos Kota Bontang.

Kontak pelindungan data: `TBD_DINSOS_DPO_CONTACT`.

### Draft teks binding warga

Saya memahami bahwa DinSos Kota Bontang memproses data pribadi saya untuk verifikasi identitas, cek status bantuan sosial, dan layanan terkait. Saya dapat mengajukan akses, koreksi, atau keberatan melalui kanal resmi DinSos.

API binding menerima hanya versi notice aktif (`privacy_notice_version`) dan mencatat versinya di audit metadata.

## 2. Retensi data

Jangan isi masa retensi tanpa keputusan DinSos/legal.

| Kategori data | Nilai keputusan |
|---|---|
| Master penerima/rumah tangga | `TBD_RETENSI_MASTER_PENERIMA` |
| Riwayat penyaluran per periode | `TBD_RETENSI_PENYALURAN` |
| File impor/staging/source import | `TBD_RETENSI_IMPORT` |
| Audit log akses/perubahan | `TBD_RETENSI_AUDIT` |
| Backup terenkripsi | `TBD_RETENSI_BACKUP` |

Mekanisme teknis minimum:

- Seleksi berbasis `periode` dan `source_import_id` integer positif.
- Retention job wajib punya mode dry-run.
- Dry-run teknis: `php artisan dinsos:retention:dry-run --periode=YYYY-MM --source-import-id=ID`.
- Penghapusan produksi wajib butuh approval tertulis.
- Statistik publik historis hanya boleh disimpan dalam bentuk agregat/anonymized.
- Bukti eksekusi retensi disimpan di kanal arsip DinSos, bukan berisi PII di git.

## 3. Audit akses berkala

Jadwal review: `TBD_AUDIT_ACCESS_INTERVAL`.

Report teknis: `php artisan dinsos:audit-access:review --since=YYYY-MM-DD`.
Report meredaksi action audit yang terlanjur berisi NIK/No.KK.

Checklist review:

- Staff aktif masih sesuai jabatan dan kebutuhan akses.
- Role `admin`, `operator`, `viewer` sesuai matriks akses.
- Akun keluar/mutasi sudah dinonaktifkan.
- Token/device penerima yang mencurigakan dicabut.
- Audit log akses detail penerima ditinjau sampling.
- Temuan dan tindak lanjut dicatat tanpa PII plaintext.

## 4. Secret/pepper policy

- Secret tidak boleh masuk git, log, screenshot, tiket, atau dokumen publik.
- Gate teknis prod: `php artisan dinsos:prod-config-check --force`.
- Gate prod gagal bila DPO, dasar pemrosesan, nilai retensi, audit access, secret store, bukti PDN, atau SLA hak subjek masih kosong/`TBD_*`.
- Gate prod gagal bila pemberitahuan privasi masih `draft-*` atau berisi `TBD_*`.
- Gate prod gagal bila teks `portal` atau `binding` kosong.
- Gate prod gagal bila `APP_DEBUG=true`.
- Gate prod gagal bila `DINSOS_IMPORT_DISK=s3` tanpa key, secret, bucket, region, dan endpoint object storage.
- `DINSOS_PII_PEPPER` hanya dari secret store production.
- Pepper production minimal 32 byte random, beda per environment.
- Pepper jangan dirotasi rutin; hash deterministik lama akan tidak cocok.
- Rotasi pepper hanya lewat migrasi terencana: dual-hash, backfill, verifikasi, cutover.
- `APP_KEY` diperlakukan kritikal; rotasi butuh rencana decrypt/re-encrypt.
- `SSO_CLIENT_SECRET`, DB password, FCM key, dan object storage key dirotasi sesuai jadwal owner.
- `.env.example` hanya placeholder, bukan nilai secret.
- FCM secret masuk gate saat modul notifikasi/Flutter dibangun.

## 5. Hak subjek data

Kanal teknis minimum:

- Warga tertaut mengajukan akses/koreksi/keberatan via `POST /api/penerima/data-right-requests`.
- Warga melihat request sendiri via `GET /api/penerima/data-right-requests`.
- Staff melihat antrean via `GET /api/staff/data-right-requests`.
- Antrean staff bisa difilter `status`/`type` dan dibatasi `per_page`.
- Operator/admin update status via `PUT /api/staff/data-right-requests/{id}`.
- Catatan request dan staff dienkripsi at-rest.
- API tidak mengekspos `nik_hash` ke response warga/staff.
- API hak subjek tidak mengekspos `user_id`/`resolved_by` ke response warga/staff.
- Catatan warga/staff ditolak bila berisi NIK/No.KK lengkap, termasuk format pakai spasi/tanda hubung.
- Audit hanya menyimpan metadata (`type`, `field`, `status`), bukan isi catatan.

Nilai yang belum boleh dikarang: SLA respons, unit penanggung jawab, dan kanal eskalasi offline.

## KEPUTUSAN DIBUTUHKAN

- Kontak DPO/pejabat pengelola PDP DinSos.
- Dasar pemrosesan final untuk notice dan binding.
- Nilai retensi tiap kategori data.
- Interval audit akses berkala.
- Secret store production dan owner rotasi.
- SLA alur akses/koreksi/keberatan warga.
- Bukti region Indonesia/PDN untuk compute, DB, dan object storage.

## Definition of Done

- Notice final disetujui dan tampil di portal publik + binding warga.
- Retensi final tertulis dan retention job dry-run tersedia.
- Audit akses berkala punya jadwal, owner, dan template bukti.
- Secret/pepper policy diterapkan di staging/prod.
- Semua perubahan punya test sesuai [`tdd/07-pdp-compliance.md`](tdd/07-pdp-compliance.md).
