import { ref } from 'vue'

export type ThemeMode = 'light' | 'dark'

const KEY = 'app-theme-mode'

function readMode(): ThemeMode {
  const v = localStorage.getItem(KEY)
  return v === 'light' ? 'light' : 'dark'
}

export const themeMode = ref<ThemeMode>(readMode())

function apply() {
  document.documentElement.setAttribute('data-theme', themeMode.value === 'dark' ? 'dark' : 'light')
}

export function setThemeMode(mode: ThemeMode) {
  themeMode.value = mode
  localStorage.setItem(KEY, mode)
  apply()
}

export function initTheme() {
  apply()
}