import { describe, it, expect, vi, beforeEach } from 'vitest'

vi.mock('@/lib/api', () => ({
  api: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    delete: vi.fn(),
  },
}))

import { api } from '@/lib/api'
import { useCrud } from '../useCrud'

const mockedApi = api as unknown as {
  get: ReturnType<typeof vi.fn>
  post: ReturnType<typeof vi.fn>
  put: ReturnType<typeof vi.fn>
  delete: ReturnType<typeof vi.fn>
}

describe('useCrud', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('fetchList mengisi items dan meta', async () => {
    mockedApi.get.mockResolvedValueOnce({
      data: {
        data: [{ id: 1, no_kk: '1111111111111111' }],
        meta: { current_page: 1, last_page: 1, total: 1, from: 1, to: 1, per_page: 15 },
      },
    })
    const crud = useCrud('/staff/households')
    await crud.fetchList({ desil: 3 })
    expect(mockedApi.get).toHaveBeenCalledWith('/staff/households', { params: { desil: 3 } })
    expect(crud.items.value).toHaveLength(1)
    expect(crud.items.value[0].no_kk).toBe('1111111111111111')
    expect(crud.meta.value?.total).toBe(1)
    expect(crud.loading.value).toBe(false)
  })

  it('create menyimpan dan mengembalikan data baru', async () => {
    mockedApi.post.mockResolvedValueOnce({ data: { data: { id: 9, no_kk: '2222222222222222' } } })
    const crud = useCrud('/staff/households')
    const created = await crud.create({ no_kk: '2222222222222222' })
    expect(mockedApi.post).toHaveBeenCalledWith('/staff/households', { no_kk: '2222222222222222' })
    expect(created.id).toBe(9)
    expect(crud.errors.value).toEqual({})
  })

  it('create menampung error 422 ke errors dan melempar ulang', async () => {
    mockedApi.post.mockRejectedValueOnce({
      response: { status: 422, data: { message: 'Data tidak valid.', errors: { no_kk: ['No KK wajib diisi.'] } } },
    })
    const crud = useCrud('/staff/households')
    await expect(crud.create({})).rejects.toBeTruthy()
    expect(crud.errors.value.no_kk).toEqual(['No KK wajib diisi.'])
  })

  it('find mengembalikan satu entitas', async () => {
    mockedApi.get.mockResolvedValueOnce({ data: { data: { id: 5, no_kk: '3333333333333333' } } })
    const crud = useCrud('/staff/households')
    const found = await crud.find(5)
    expect(mockedApi.get).toHaveBeenCalledWith('/staff/households/5')
    expect(found.id).toBe(5)
  })

  it('remove memanggil delete dengan id', async () => {
    mockedApi.delete.mockResolvedValueOnce({})
    const crud = useCrud('/staff/households')
    await crud.remove(7)
    expect(mockedApi.delete).toHaveBeenCalledWith('/staff/households/7')
  })

  it('update menampung error 422 ke errors dan melempar ulang', async () => {
    mockedApi.put.mockRejectedValueOnce({
      response: { status: 422, data: { message: 'Data tidak valid.', errors: { nama: ['wajib diisi'] } } },
    })
    const crud = useCrud('/staff/households')
    await expect(crud.update(1, {})).rejects.toBeTruthy()
    expect(crud.errors.value.nama).toEqual(['wajib diisi'])
  })

  it('update sukses menghapus errors yang tersisa', async () => {
    mockedApi.post.mockRejectedValueOnce({
      response: { status: 422, data: { errors: { nama: ['wajib diisi'] } } },
    })
    mockedApi.put.mockResolvedValueOnce({ data: { data: { id: 1, nama: 'Budi' } } })
    const crud = useCrud('/staff/households')
    await expect(crud.create({})).rejects.toBeTruthy()
    expect(crud.errors.value.nama).toBeDefined()
    await crud.update(1, { nama: 'Budi' })
    expect(crud.errors.value).toEqual({})
  })

  it('remove sukses menghapus errors yang tersisa dari operasi sebelumnya', async () => {
    mockedApi.post.mockRejectedValueOnce({
      response: { status: 422, data: { errors: { no_kk: ['No KK wajib diisi.'] } } },
    })
    mockedApi.delete.mockResolvedValueOnce({})
    const crud = useCrud('/staff/households')
    await expect(crud.create({})).rejects.toBeTruthy()
    expect(crud.errors.value.no_kk).toBeDefined()
    await crud.remove(7)
    expect(crud.errors.value).toEqual({})
  })
})
