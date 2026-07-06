# Cloudflare WAF & Edge Rate Limit Runbook

Status: draft operasional. Rule final masih keputusan owner/DinSos.

## Tujuan

- WAF aktif di depan API dan SPA production.
- Edge rate-limit melindungi endpoint publik dari scraping massal.
- Bukti uji tersimpan tanpa secret, token, NIK, No.KK, atau alamat plaintext.

## Env Wajib

```dotenv
DINSOS_WAF_ENABLED=false
DINSOS_WAF_PROVIDER=TBD_WAF_PROVIDER
DINSOS_WAF_PUBLIC_API_RULE=
DINSOS_WAF_CHECK_STATUS_RULE=
DINSOS_WAF_TESTED_AT=
DINSOS_WAF_EVIDENCE=TBD_WAF_EVIDENCE
DINSOS_WAF_RUNBOOK=docs/runbooks/cloudflare-waf.md
```

## Rule Minimum

- Provider wajib `cloudflare`.
- `GET /api/public/*` punya WAF/rate-limit rule per IP.
- `GET /api/penerima/cek-status` punya WAF/rate-limit rule per IP/user signal yang tersedia.
- Tidak ada public bulk export berisi PII plaintext.
- Rule tidak menulis query/token/captcha payload ke log publik.

## Preflight

```bash
cd backend
php artisan dinsos:waf:check
php artisan dinsos:prod-config-check
```

Production wajib gagal bila WAF belum aktif, provider bukan Cloudflare, rule ID/nama
minimum belum dicatat, tanggal uji hilang, referensi bukti kosong, atau runbook hilang.

## Bukti Minimal

Template: [`../evidence-templates/phase04-hardening.md`](../evidence-templates/phase04-hardening.md#cloudflare-waf-evidence).

- Screenshot/ringkasan Cloudflare WAF rule untuk public API.
- Screenshot/ringkasan Cloudflare WAF rule untuk cek-status.
- Bukti uji rate-limit menghasilkan block/challenge sesuai policy.
- Tanggal bukti masuk `DINSOS_WAF_TESTED_AT` format `YYYY-MM-DD`.
- Referensi bukti masuk `DINSOS_WAF_EVIDENCE`.

## KEPUTUSAN DIBUTUHKAN

- Cloudflare zone/account production.
- Threshold rate-limit public API.
- Threshold rate-limit cek-status.
- Mode aksi final: block, managed challenge, atau log-only saat awal rilis.
