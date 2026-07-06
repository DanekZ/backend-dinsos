# Notification TDD

> Berlaku untuk FCM/device registration/push job. Belum dibangun; dipakai saat fase Flutter/notification dimulai.

## Scope awal

- Register/update `recipient_devices.fcm_token`.
- Kirim push saat status penyaluran berubah.
- Target hanya device penerima terkait.
- Tidak ada PII di payload push.

## Test wajib

| Komponen | Test |
|---|---|
| Device endpoint | auth `penerima`, validasi token, upsert by `sso_sub`/user |
| Device model | token unique bila diputuskan, timestamps, verified flag |
| Push service | membangun payload no-PII |
| Push job | dispatch saat event relevan, idempotent/retry-safe |
| Authorization | staff tidak bisa register device penerima |
| Privacy | payload tidak berisi NIK, No.KK, alamat, nominal bila tidak perlu |

## Contract awal

> **KEPUTUSAN DIBUTUHKAN:** endpoint final belum ada. Jangan implement sebelum path/payload diputuskan.

Kandidat minimal:

```http
POST /api/penerima/devices
{ "fcm_token": "...", "platform": "android" }
```

Response:

```json
{ "message": "Perangkat berhasil didaftarkan." }
```

## Payload push

Gunakan data generik:

```json
{
  "title": "Status bantuan diperbarui",
  "body": "Buka aplikasi DinSos Bontang untuk melihat status terbaru.",
  "data": { "type": "disbursement_updated" }
}
```

## Commands

```bash
cd backend
vendor/bin/pest tests/Feature/Notification
vendor/bin/pest tests/Unit/Notification
```

## LOC gates

- `FcmNotifier` <=500 LOC, tiap method <=20 LOC.
- Job push <=100 LOC.
- Controller endpoint <=120 LOC.

## Larangan

- Jangan kirim NIK, No.KK, alamat, tanggal lahir, atau token auth di push.
- Jangan kirim push ke semua device tanpa filter `nik_hash`/link penerima.
- Jangan retry non-idempotent tanpa idempotency key/log.
