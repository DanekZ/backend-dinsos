# TDD Standards

> Berlaku untuk semua fase. Jangan mulai implementasi sebelum test target dan DoD jelas.

## Siklus wajib

1. Tulis test gagal untuk kontrak terkecil.
2. Jalankan test spesifik, pastikan gagal karena fitur belum ada.
3. Implement minimum code.
4. Jalankan test spesifik sampai hijau.
5. Jalankan suite area terdampak.
6. Refactor kecil bila perlu, test tetap hijau.

## Batas ukuran

- File code baru: maksimal **500 LOC**.
- Function/method baru: maksimal **20 LOC**.
- Jika function butuh lebih dari 20 LOC, ekstrak helper kecil atau kurangi scope.
- Jika file mendekati 500 LOC, pecah berdasarkan domain nyata, bukan folder "utils" generik.
- Jangan tambah abstraction "untuk nanti".
- Backend gate: `tests/Feature/Architecture/BackendSizeLimitTest.php` menjaga `app/routes/tests` <=500 LOC dan function `app/routes` <=20 LOC.

## Minimal test per perubahan

| Perubahan | Test wajib |
|---|---|
| Service/domain logic | Unit/feature test happy path + edge utama |
| Controller/API | Feature test status, payload, authz |
| Vue view | Unit/component test API call, state, event |
| Router/auth guard | Route test role/audience/redirect |
| Job/queue | Feature test dispatch + side effect idempotent |
| Notification | Contract test payload + recipient filtering |
| Infra config | Smoke/CI check yang bisa dijalankan |

## Privacy/security gates

- Public response test harus assert tidak ada NIK, No.KK, alamat, token, atau PII plaintext.
- Penerima route harus own-data only.
- Staff route harus reject `penerima`.
- Penerima route harus reject `staff`.
- SSO callback token harus distrip dari URL.
- Error auth/binding/PIN tidak boleh enumerasi NIK.

## Command gate

```bash
# Backend
cd backend && vendor/bin/pest

# Web
cd web && npm run type-check && npm run test:unit
```

## Commit rule

- Commit per task kecil.
- Commit message conventional: `feat(...)`, `fix(...)`, `test(...)`, `docs(...)`.
- Jangan commit tanpa test hijau untuk area yang disentuh.

## Bila test sulit

Tulis dulu seam paling kecil yang membuat perilaku observable: pure helper, API resource, route guard, atau adapter contract. Jangan lompat ke test manual.
