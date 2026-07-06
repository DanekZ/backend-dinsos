# Flutter TDD

> Berlaku untuk app Android warga. Folder `mobile/` belum ada.

## Test stack target

- `flutter_test` untuk widget/unit.
- Mock HTTP client untuk API.
- Mock secure storage.
- Integration test minimal untuk login/browse bila infra siap.

## Modul awal

| Modul | Test wajib |
|---|---|
| Auth repository | login SSO PKCE handoff, token save/load/logout |
| Secure storage | token tidak disimpan plaintext selain storage aman |
| Public dashboard | loading/success/error dari `/public/dashboard` |
| Public penerima | masked data only, filter/pagination |
| Cek status | 200 render, 409 unlinked CTA, 401 logout |
| Device registration | FCM token dikirim setelah login |
| API client | Authorization header, 401 handling |

## Screen checklist

- [ ] Widget test loading.
- [ ] Widget test success.
- [ ] Widget test error/empty.
- [ ] Repository test API path/payload.
- [ ] Accessibility label untuk tombol utama.
- [ ] Bahasa Indonesia.
- [ ] File Dart <=500 LOC.
- [ ] Function/method Dart <=20 LOC.

## Commands target

```bash
cd mobile
flutter test
flutter analyze
```

## SSO gates

> **KEPUTUSAN DIBUTUHKAN:** package name, Android App Links, client SSO publik, dan audience API.

Test harus membuktikan:

- PKCE verifier/challenge dibuat.
- Redirect hanya accepted dari domain resmi.
- Token disimpan di secure storage.
- Logout menghapus token dan device state lokal.

## Privacy gates

- Public screen hanya masked data.
- Log/debug output tidak berisi token/NIK.
- Crash/error report tidak mengirim payload PII.

## Larangan

- Jangan bangun iOS.
- Jangan buat staff mobile kecuali diputuskan eksplisit.
- Jangan hardcode URL prod; pakai environment config.
