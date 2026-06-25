import { ref } from 'vue'

export interface Toast {
  id: number
  message: string
  type: 'success' | 'error'
}

const toasts = ref<Toast[]>([])
let counter = 0

function dismiss(id: number) {
  toasts.value = toasts.value.filter((t) => t.id !== id)
}

function push(message: string, type: 'success' | 'error' = 'success') {
  const id = ++counter
  toasts.value.push({ id, message, type })
  setTimeout(() => dismiss(id), 4000)
}

export function useToast() {
  return {
    toasts,
    push,
    success: (m: string) => push(m, 'success'),
    error: (m: string) => push(m, 'error'),
    dismiss,
  }
}
