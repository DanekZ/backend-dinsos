import { ref, type Ref } from 'vue'

export interface CrudMeta {
  current_page: number
  last_page: number
  total: number
  from: number | null
  to: number | null
  per_page: number
}

export function useCrud(resourcePath: string) {
  const { $api } = useNuxtApp()
  const items: Ref<any[]> = ref([])
  const meta: Ref<CrudMeta | null> = ref(null)
  const loading = ref(false)
  const errors: Ref<Record<string, string[]>> = ref({})

  function handleError(err: any): never {
    if (err?.response?.status === 422 && err.response.data?.errors) {
      errors.value = err.response.data.errors
    }
    throw err
  }

  async function fetchList(params: Record<string, any> = {}): Promise<void> {
    loading.value = true
    errors.value = {}
    try {
      const res = await $api.get(resourcePath, { params })
      items.value = res.data.data ?? []
      meta.value = res.data.meta ?? null
    } finally {
      loading.value = false
    }
  }

  async function find(id: number | string): Promise<any> {
    const res = await $api.get(`${resourcePath}/${id}`)
    return res.data.data ?? res.data
  }

  async function create(payload: Record<string, any>): Promise<any> {
    errors.value = {}
    try {
      const res = await $api.post(resourcePath, payload)
      return res.data.data ?? res.data
    } catch (err) {
      return handleError(err)
    }
  }

  async function update(id: number | string, payload: Record<string, any>): Promise<any> {
    errors.value = {}
    try {
      const res = await $api.put(`${resourcePath}/${id}`, payload)
      return res.data.data ?? res.data
    } catch (err) {
      return handleError(err)
    }
  }

  async function remove(id: number | string): Promise<void> {
    errors.value = {}
    try {
      await $api.delete(`${resourcePath}/${id}`)
    } catch (err) {
      return handleError(err)
    }
  }

  return { items, meta, loading, errors, fetchList, find, create, update, remove }
}
