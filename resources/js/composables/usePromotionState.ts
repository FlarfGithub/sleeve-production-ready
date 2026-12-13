import { ref, watch, type Ref } from 'vue'

export function usePromotionState<T extends object>(key: string, initial: T) {
  const temporary = ref(false)
  let saved: Partial<T> = {}
  try {
    saved = JSON.parse(sessionStorage.getItem(key) || '{}')
  } catch {
    temporary.value = true
  }
  const state = ref({ ...initial, ...saved }) as Ref<T>
  watch(state, value => {
    try {
      sessionStorage.setItem(key, JSON.stringify(value))
    } catch {
      temporary.value = true
    }
  }, { deep: true })
  return { state, temporary }
}

export function useCopy() {
  const status = ref<'ready' | 'copied' | 'error'>('ready')
  let timer: number
  async function copy(text: string) {
    try {
      await navigator.clipboard.writeText(text)
      status.value = 'copied'
    } catch {
      status.value = 'error'
    }
    clearTimeout(timer)
    timer = window.setTimeout(() => status.value = 'ready', 2200)
  }
  return { copy, status }
}
