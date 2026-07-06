# TDD — API Stabilization

> Berlaku untuk kontrak Swagger/OpenAPI sebelum Flutter, staging, atau klien eksternal.

## Scope

- OpenAPI sebagai kontrak API yang dibaca manusia dan klien.
- Sinkron route Laravel dengan `backend/public/openapi.yaml`.
- Response contract untuk tiap operasi.
- Gate anti-PII untuk API publik.

## Test wajib

| Perubahan | Test |
|---|---|
| Route API baru/ubah method/path | Route sync test wajib gagal dulu sampai OpenAPI diperbarui |
| Path param route baru/ubah (`{id}`) | OpenAPI wajib punya `in: path` parameter dengan nama sama |
| Response baru/ubah envelope | OpenAPI success response wajib punya schema/ref eksplisit |
| Response success JSON baru/ubah | Schema response wajib punya `example` sintetis tanpa data nyata/PII |
| Response success JSON baru/ubah | Schema response wajib punya `required` field top-level |
| Response error JSON baru/ubah | Component response wajib pakai schema `Error` atau `ValidationError` |
| Request body JSON baru/ubah | OpenAPI wajib eksplisit `required: true/false` |
| Public endpoint baru | Runtime PII sentinel test otomatis mencakup route tersebut |
| Public JSON route non-captcha baru | Public API smoke inventory wajib ikut route, assert `application/json`, envelope `data`, dan tidak memuat key/nilai PII |
| Public/staff endpoint utama berubah | Runtime response contract smoke wajib assert key minimal |
| Auth endpoint baru | Authenticated route wajib punya `security: [{sanctum: []}]` |
| Staff/penerima/admin guard berubah | Auth matrix + route inventory wajib reject role/ability silang |
| Schema publik baru | Tidak boleh ada `nik`, `no_kk`, `alamat`, atau `token` |
| Audit-sensitive action berubah | Login, import, report/export, detail PII, dan data change wajib punya audit test |
| Import commit berubah | Duplicate hash, malformed row, retry job, committed no-op, dan partial failure wajib tidak merusak data |

## Gate

- `backend/public/openapi.yaml` maksimal 500 LOC.
- Jangan tambah dependency parser OpenAPI sebelum regex gate tidak cukup.
- Jangan dokumentasikan hash/internal id di response warga/staff.
- Example OpenAPI hanya data sintetis; jangan pakai NIK/No.KK/alamat/token nyata.
- Error envelope tetap `{message, errors, code?}` bila endpoint memakai JSON error.
- Semua `$ref` request/response/schema OpenAPI wajib resolvable.
- Test pakai data sintetis saja.

## Command gate

```bash
cd backend && vendor/bin/pest tests/Feature/Auth/RoleMatrixTest.php
cd backend && vendor/bin/pest tests/Feature/OpenApiDocsTest.php tests/Feature/Documentation/OpenApiContractTest.php tests/Feature/Public/PublicTransparencyTest.php
cd backend && vendor/bin/pest tests/Feature/Security/PublicApiSmokeCommandTest.php tests/Feature/Security/RuntimeResponseContractTest.php tests/Feature/Security/AuditCoverageTest.php
cd backend && vendor/bin/pest tests/Feature/Import/ImportCommitterTest.php
```
