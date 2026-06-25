import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createRouter, createWebHistory } from 'vue-router'
import ImportWizardView from '../ImportWizardView.vue'

vi.mock('@/lib/api', () => ({
  api: { get: vi.fn(), post: vi.fn() },
}))

const toastSuccess = vi.fn()
const toastError = vi.fn()
vi.mock('@/composables/useToast', () => ({
  useToast: () => ({ success: toastSuccess, error: toastError }),
}))

import { api } from '@/lib/api'

const RoleGateStub = { name: 'RoleGate', template: '<div><slot /></div>' }
const AppButtonStub = {
  name: 'AppButton',
  props: ['variant', 'type', 'disabled', 'loading'],
  template: '<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
}
const DataTableStub = {
  name: 'DataTable',
  props: ['columns', 'rows', 'loading'],
  template: `<table><tbody><tr v-for="(r,i) in rows" :key="i" class="data-row"
    :class="{ invalid: r.is_valid === false }">
    <td>{{ r.row_no }}</td>
    <td><slot name="cell-errors" :row="r">{{ (r.errors||[]).join(', ') }}</slot></td>
  </tr></tbody></table>`,
}

function makeRouter() {
  const router = createRouter({
    history: createWebHistory(),
    routes: [
      { path: '/import', name: 'imports', component: { template: '<div />' } },
      { path: '/import/wizard', name: 'import-wizard', component: { template: '<div />' } },
    ],
  })
  router.push('/import/wizard')
  return router
}

function factory(router: ReturnType<typeof makeRouter>) {
  return mount(ImportWizardView, {
    global: {
      plugins: [router],
      stubs: {
        RoleGate: RoleGateStub,
        AppButton: AppButtonStub,
        DataTable: DataTableStub,
      },
    },
  })
}

function makeFile() {
  return new File(['no_kk,alamat\n1234567890123456,Jl Sintetis'], 'data.csv', {
    type: 'text/csv',
  })
}

async function setFile(wrapper: ReturnType<typeof factory>) {
  const input = wrapper.get('input[type="file"]')
  Object.defineProperty(input.element, 'files', { value: [makeFile()], configurable: true })
  await input.trigger('change')
}

describe('ImportWizardView', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    toastSuccess.mockReset()
    toastError.mockReset()
  })

  it('langkah 1: unggah mengirim file + jenis (multipart) dan maju ke langkah 2', async () => {
    vi.mocked(api.post).mockResolvedValueOnce({
      data: { id: 55, status: 'uploaded' },
    })
    const router = makeRouter()
    const wrapper = factory(router)

    await wrapper.get('select[data-test="jenis"]').setValue('bansos')
    await setFile(wrapper)
    await wrapper.get('[data-test="upload-btn"]').trigger('click')
    await flushPromises()

    expect(api.post).toHaveBeenCalledTimes(1)
    const [url, payload, config] = vi.mocked(api.post).mock.calls[0]!
    expect(url).toBe('/staff/imports')
    expect(payload).toBeInstanceOf(FormData)
    expect((payload as FormData).get('jenis')).toBe('bansos')
    expect((payload as FormData).get('file')).toBeInstanceOf(File)
    expect(config).toMatchObject({
      headers: { 'Content-Type': 'multipart/form-data' },
    })
    expect(wrapper.html()).toContain('Langkah 2')
  })

  it('langkah 3: stage menampilkan jumlah dan preview menampilkan baris + error', async () => {
    vi.mocked(api.post)
      .mockResolvedValueOnce({ data: { id: 55, status: 'uploaded' } }) // upload
      .mockResolvedValueOnce({
        data: { total_rows: 2, ok_rows: 1, error_rows: 1, status: 'preview' },
      }) // stage
    vi.mocked(api.get).mockResolvedValueOnce({
      data: {
        id: 55,
        jenis: 'bansos',
        status: 'preview',
        rows: {
          data: [
            { row_no: 1, raw_json: {}, errors: [], is_valid: true },
            { row_no: 2, raw_json: {}, errors: ['no_kk tidak valid'], is_valid: false },
          ],
          meta: { current_page: 1, last_page: 1, total: 2 },
        },
      },
    })

    const router = makeRouter()
    const wrapper = factory(router)

    // step 1 -> 2
    await wrapper.get('select[data-test="jenis"]').setValue('bansos')
    await setFile(wrapper)
    await wrapper.get('[data-test="upload-btn"]').trigger('click')
    await flushPromises()

    // step 2 -> 3 (skip mapping)
    await wrapper.get('[data-test="to-stage-btn"]').trigger('click')

    // step 3: run stage
    await wrapper.get('[data-test="stage-btn"]').trigger('click')
    await flushPromises()

    expect(api.post).toHaveBeenLastCalledWith('/staff/imports/55/stage')
    expect(api.get).toHaveBeenCalledWith('/staff/imports/55')
    expect(wrapper.text()).toContain('Total Baris: 2')
    expect(wrapper.text()).toContain('Valid: 1')
    expect(wrapper.text()).toContain('Error: 1')
    expect(wrapper.findAll('.data-row')).toHaveLength(2)
    expect(wrapper.find('.data-row.invalid').exists()).toBe(true)
    expect(wrapper.text()).toContain('no_kk tidak valid')
  })

  it('langkah 4: commit mengirim POST dan menampilkan toast sukses', async () => {
    vi.mocked(api.post)
      .mockResolvedValueOnce({ data: { id: 55, status: 'uploaded' } }) // upload
      .mockResolvedValueOnce({
        data: { total_rows: 1, ok_rows: 1, error_rows: 0, status: 'preview' },
      }) // stage
      .mockResolvedValueOnce({ status: 202, data: {} }) // commit
    vi.mocked(api.get).mockResolvedValueOnce({
      data: {
        id: 55,
        jenis: 'bansos',
        status: 'preview',
        rows: {
          data: [{ row_no: 1, raw_json: {}, errors: [], is_valid: true }],
          meta: { current_page: 1, last_page: 1, total: 1 },
        },
      },
    })

    const router = makeRouter()
    const push = vi.spyOn(router, 'push')
    const wrapper = factory(router)

    await wrapper.get('select[data-test="jenis"]').setValue('bansos')
    await setFile(wrapper)
    await wrapper.get('[data-test="upload-btn"]').trigger('click')
    await flushPromises()
    await wrapper.get('[data-test="to-stage-btn"]').trigger('click')
    await wrapper.get('[data-test="stage-btn"]').trigger('click')
    await flushPromises()

    await wrapper.get('[data-test="commit-btn"]').trigger('click')
    await flushPromises()

    expect(api.post).toHaveBeenLastCalledWith('/staff/imports/55/commit')
    expect(toastSuccess).toHaveBeenCalledWith('Impor diproses di latar belakang')
    expect(push).toHaveBeenCalledWith({ name: 'imports' })
  })

  it('tombol unggah nonaktif sebelum file & jenis dipilih', async () => {
    const router = makeRouter()
    const wrapper = factory(router)
    const btn = wrapper.get('[data-test="upload-btn"]')
    expect((btn.element as HTMLButtonElement).disabled).toBe(true)
  })
})
