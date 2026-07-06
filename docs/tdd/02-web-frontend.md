# Web Frontend TDD

> Berlaku untuk Vue SPA staff, portal publik, area warga, store, router, composable, layout.

## Test stack

- Vitest + Vue Test Utils.
- Pinia real untuk guard/store state; mock API client.
- Stub UI komponen hanya bila test fokus view logic.

## Pola test per bagian

| Bagian | Test wajib |
|---|---|
| Store auth | token persisted, `fetchMe`, role getter, logout clear |
| Router guard | guest/staff/penerima redirect, forbidden, public allowed |
| Public view | API call, loading, empty/error, PII absence in HTML |
| Warga view | API call, 409 unlinked CTA, SSO token stripped |
| Staff CRUD view | list/form submit, role-gated actions, 422 inline errors |
| Import wizard | upload-stage-preview-commit state transitions |
| Layout/nav | target link benar per role/audience |

## View checklist

- [ ] Test loading state.
- [ ] Test success render.
- [ ] Test error/empty state.
- [ ] Test API path + payload.
- [ ] Test navigation/event penting.
- [ ] UI string Bahasa Indonesia.
- [ ] Tidak ada fake data di production view.
- [ ] File `.vue` <=500 LOC.
- [ ] Function dalam `<script setup>` <=20 LOC.

## Privacy gates

- Public view wajib assert sentinel NIK/No.KK/alamat tidak muncul di `wrapper.html()`.
- Callback SSO wajib assert `history.replaceState` menghapus `token`.
- Area warga tidak boleh expose data user lain via route param.

## Commands

```bash
cd web
npm run test:unit -- src/views/<area>/__tests__/<View>.spec.ts --run
npm run type-check
npm run test:unit -- --run
```

## Router rule

- Guest ke `/warga/*` -> `/masuk`.
- Guest ke staff protected -> `/login`.
- `penerima` ke staff -> `/forbidden`.
- staff ke warga -> `/dashboard`.
- Public routes tanpa auth.

## Larangan

- Jangan ubah `api.ts` global 401 behavior kecuali fase memang meminta.
- Jangan tambah chart/table lib untuk UI yang bisa dibuat dengan CSS/simple component.
- Jangan menaruh token di log, toast, DOM, atau URL setelah callback.
