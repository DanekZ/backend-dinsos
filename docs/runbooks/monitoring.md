# Monitoring & Error Tracking Runbook

> Draft operasional. Provider final masih keputusan owner/DinSos.

## Tujuan

- Error backend/web masuk kanal error tracking.
- Uptime API + SPA dipantau dari luar server.
- Alert masuk kanal operasional yang dijaga PIC.

## Env Wajib

```env
DINSOS_MONITORING_PROVIDER=TBD_MONITORING_PROVIDER
DINSOS_ERROR_TRACKING_ENABLED=false
DINSOS_UPTIME_MONITOR_URL=
DINSOS_ALERT_CHANNEL=
DINSOS_MONITORING_TESTED_AT=
DINSOS_MONITORING_EVIDENCE=TBD_MONITORING_EVIDENCE
DINSOS_MONITORING_RUNBOOK=docs/runbooks/monitoring.md
```

## Preflight

```bash
cd backend
php artisan dinsos:monitoring:check
php artisan dinsos:prod-config-check --force
```

Production wajib gagal bila provider, error tracking, uptime monitor, alert channel,
tanggal uji alert, referensi bukti, atau runbook belum valid.

## Bukti Minimal

Template: [`../evidence-templates/phase04-hardening.md`](../evidence-templates/phase04-hardening.md#monitoring-evidence).

- Screenshot/ringkasan monitor API `GET /api/public/dashboard`.
- Screenshot/ringkasan monitor SPA.
- Bukti alert test terkirim ke kanal operasional.
- Bukti error test tertangkap error tracking.
- Tanggal bukti masuk `DINSOS_MONITORING_TESTED_AT` format `YYYY-MM-DD`.
- Referensi bukti masuk `DINSOS_MONITORING_EVIDENCE`.

## KEPUTUSAN DIBUTUHKAN

- `DINSOS_MONITORING_PROVIDER`.
- Kanal alert final (`DINSOS_ALERT_CHANNEL`) dan PIC.
- Target uptime/SLO production.
