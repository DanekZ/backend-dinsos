# Backend TDD

> Berlaku untuk Laravel API, domain service, controller, middleware, job, resource, import, auth.

## Test stack

- Pest untuk feature/unit.
- `RefreshDatabase` untuk flow DB.
- Factory untuk data domain.
- Mock hanya untuk boundary eksternal: SSO, FCM, storage, HTTP.

## Pola test per modul

| Modul | Test wajib |
|---|---|
| Auth/SSO | token ability, issuer/audience, nonce/state, logout, no token leak |
| NIK/PIN | generic error, lockout, success token `penerima`, no enumeration |
| Binding | match NIK+nama+tgl_lahir, mismatch generic, one-record-one-user |
| CekStatus | own-data only, unlinked 409, staff rejected |
| Public API | aggregate/masked only, no PII sentinel |
| Staff CRUD | role matrix, validation 422, audit written |
| Import | stage validation, commit valid-only, dedup hash, status guard |
| Audit | newest-first, filters, no plaintext PII |

## Service/module checklist

- [ ] Test file dibuat sebelum service/controller baru.
- [ ] Happy path jelas.
- [ ] Minimal satu failure/edge path.
- [ ] Authz/authn diuji bila endpoint protected.
- [ ] Audit diuji bila write/check sensitif.
- [ ] PII absence diuji bila response keluar app.
- [ ] Function baru <=20 LOC.
- [ ] File baru <=500 LOC.

## Naming

- Feature test: `backend/tests/Feature/<Domain>/<Behavior>Test.php`.
- Unit test: `backend/tests/Unit/<Domain>/<Class>Test.php`.
- Test name pakai kalimat perilaku: `it('rejects staff token from penerima route')`.

## Fixtures

- Pakai NIK sintetis 16 digit.
- Jangan hardcode data nyata warga.
- Sentinel PII harus unik supaya bisa dicari di JSON response.

## Gates per task

```bash
cd backend
vendor/bin/pest tests/Feature/<Domain>/<NewTest>.php
vendor/bin/pest
```

## Larangan

- Jangan query NIK/No.KK plaintext.
- Jangan log token, URL callback berisi token, NIK, No.KK, alamat.
- Jangan membuat service baru kalau controller/resource kecil sudah cukup.
