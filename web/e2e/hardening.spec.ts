import { expect, test, type Page, type Route } from '@playwright/test'

const TOKEN_KEY = 'dinsos_token'
const admin = { id: 1, nama: 'Admin Dinsos', role: 'admin', email: 'admin@dinsos.test' }
const warga = { id: 9, nama: 'Siti Aminah', role: 'penerima' }

async function fulfillJson(route: Route, body: unknown, status = 200): Promise<void> {
  await route.fulfill({
    status,
    contentType: 'application/json',
    body: JSON.stringify(body),
  })
}

async function mockJson(page: Page, url: string, body: unknown, status = 200): Promise<void> {
  await page.route(url, (route) => fulfillJson(route, body, status))
}

async function seedToken(page: Page, user = admin): Promise<void> {
  await mockJson(page, '**/api/auth/me', { user })
  await page.addInitScript(([key, token]) => {
    localStorage.setItem(key, token)
  }, [TOKEN_KEY, 'e2e-token'])
}

async function mockDashboard(page: Page): Promise<void> {
  await mockJson(page, '**/api/staff/dashboard', {
    summary: { total_penerima: 123, total_kk: 45, total_difabel: 6 },
    total_dana: 75000000,
    distribusi_desil: { '1': 10, '2': 20 },
    difabel_per_jenis: { fisik: 6 },
    penerima_per_kelurahan: { Berbas: 42 },
  })
}

async function mockStatus(page: Page): Promise<void> {
  await mockJson(page, '**/api/penerima/cek-status', {
    data: {
      profil: { nama: 'Siti Aminah' },
      desil: 2,
      difabel: true,
      disbursements: [{ id: 1, program_id: 3, periode: '2026-01', nominal: 500000, status: 'disalurkan' }],
    },
  })
}

async function mockImportWizard(page: Page): Promise<void> {
  await page.route('**/api/staff/imports**', (route) => {
    const req = route.request()
    const path = new URL(req.url()).pathname
    if (req.method() === 'POST' && path.endsWith('/staff/imports')) return fulfillJson(route, { id: 7 })
    if (path.endsWith('/staff/imports/7/stage')) return fulfillJson(route, { total_rows: 1, ok_rows: 1, error_rows: 0 })
    if (path.endsWith('/staff/imports/7/commit')) return fulfillJson(route, { message: 'ok' })
    if (path.endsWith('/staff/imports/7')) return fulfillJson(route, { rows: { data: [{ row_no: 1, raw_json: { nama: 'Siti' }, errors: [], is_valid: true }] } })
    return fulfillJson(route, { data: [] })
  })
}

test('staff login renders dashboard aggregate', async ({ page }) => {
  await mockJson(page, '**/api/auth/login', { token: 'staff-token', user: admin })
  await mockDashboard(page)
  await page.goto('/login')
  await page.getByLabel('Email').fill('admin@dinsos.test')
  await page.getByLabel('Kata Sandi').fill('secret')
  await page.getByRole('button', { name: 'Masuk' }).click()
  await expect(page).toHaveURL(/\/dashboard\/home$/)
  await expect(page.getByTestId('stat-total-penerima')).toContainText('123')
})

test('warga SSO BFF callback strips token and loads status', async ({ page }) => {
  await mockJson(page, '**/api/auth/sso/redirect**', { authorize_url: 'http://127.0.0.1:4173/auth/sso/callback?token=sso-token' })
  await mockJson(page, '**/api/auth/me', { user: warga })
  await mockStatus(page)
  await page.goto('/masuk')
  await page.getByTestId('sso-button').click()
  await expect(page).toHaveURL(/\/warga\/cek-status$/)
  await expect(page).not.toHaveURL(/token=/)
  await expect(page.getByText('Siti Aminah')).toBeVisible()
})

test('warga unlinked status can submit binding form', async ({ page }) => {
  await mockJson(page, '**/api/auth/pin/login', { token: 'pin-token', user: warga })
  await mockJson(page, '**/api/penerima/cek-status', { message: 'Data penerima belum tertaut.' }, 409)
  await mockJson(page, '**/api/auth/recipient/bind', { message: 'Data berhasil ditautkan.' })
  await page.goto('/masuk')
  await page.getByLabel('NIK').fill('6474010203900001')
  await page.getByLabel('PIN').fill('123456')
  await page.getByRole('button', { name: 'Masuk dengan PIN' }).click()
  await page.getByRole('link', { name: 'Tautkan data' }).click()
  await page.getByLabel('NIK').fill('6474010203900001')
  await page.getByLabel('Nama').fill('Siti Aminah')
  await page.getByLabel('Tanggal lahir').fill('1990-01-02')
  await page.getByRole('button', { name: 'Tautkan data' }).click()
  await expect(page.getByText('Data berhasil ditautkan.')).toBeVisible()
})

test('staff import wizard reaches commit step', async ({ page }) => {
  await seedToken(page)
  await mockImportWizard(page)
  await page.goto('/import/wizard')
  await page.getByTestId('jenis').selectOption('bansos')
  await page.locator('input[type="file"]').setInputFiles({ name: 'bansos.csv', mimeType: 'text/csv', buffer: Buffer.from('nama\nSiti\n') })
  await page.getByTestId('upload-btn').click()
  await page.getByTestId('to-stage-btn').click()
  await page.getByTestId('stage-btn').click()
  await expect(page.getByText('Total Baris: 1')).toBeVisible()
  await page.getByTestId('commit-btn').click()
  await expect(page).toHaveURL(/\/import$/)
})
