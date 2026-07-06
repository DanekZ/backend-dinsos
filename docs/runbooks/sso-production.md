# SSO Production Coordination Runbook

Tujuan: memastikan DinSos siap memakai `Project_SSO` production/staging tanpa nilai auth yang ditebak agent.

## Evidence wajib

- Client staff confidential terdaftar.
- Client warga/web terdaftar.
- `SSO_REDIRECT_URI`, `SSO_POST_LOGOUT_REDIRECT_URI`, `SSO_SPA_CALLBACK_URL`, dan `SSO_BACKCHANNEL_LOGOUT_URI` memakai HTTPS production.
- `FRONTEND_URL` masuk `SSO_CORS_ALLOWED_ORIGINS` di `Project_SSO`.
- Audience API final terisi di `SSO_API_AUDIENCE`.
- App Links Flutter diverifikasi.
- Login staff dan warga berhasil diuji di staging.
- Keputusan `citizen_identity` dan OTP terdokumentasi.

## Command

```bash
cd backend
php artisan dinsos:sso:check
php artisan dinsos:prod-config-check
```

## Env bukti

```dotenv
SSO_PROD_STAFF_CLIENT_REGISTERED=true
SSO_PROD_WARGA_CLIENT_REGISTERED=true
SSO_API_AUDIENCE=dinsos-bansos-api
SSO_CORS_ALLOWED_ORIGINS=https://TBD_DINSOS_WEB_ORIGIN
SSO_FLUTTER_APP_LINK_VERIFIED=true
SSO_CITIZEN_IDENTITY_DECISION=TBD_DECISION
SSO_OTP_GATEWAY_DECISION=TBD_DECISION
SSO_STAFF_LOGIN_TESTED_AT=YYYY-MM-DD
SSO_WARGA_LOGIN_TESTED_AT=YYYY-MM-DD
```

## KEPUTUSAN DIBUTUHKAN

- URL final web/API production.
- Dedicated atau shared API audience.
- Aktifkan `citizen_identity` scope atau tetap binding manual.
- Gateway OTP final.
- Bukti App Links Flutter.
