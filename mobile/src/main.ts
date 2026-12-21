import { createApp } from 'vue'
import { createPinia } from 'pinia'

import PrimeVue from 'primevue/config'
import Aura from '@primeuix/themes/aura'
import { definePreset } from '@primeuix/themes'
import { initTheme } from './theme'

import App from './App.vue'
import ToastService from 'primevue/toastservice'
import router from './router'
import { i18n } from './i18n'
import { useAuthStore } from './stores/auth'
import { useGuestStore } from './stores/guest'
import { useImpersonationStore } from './stores/impersonation'

import 'primeicons/primeicons.css'
import './assets/theme.css'

const app = createApp(App)

const pinia = createPinia()
app.use(pinia)
app.use(router)
app.use(i18n)
app.use(ToastService)

// Restore session from local storage if possible
const auth = useAuthStore(pinia)
auth.initFromStorage()
useGuestStore(pinia).initFromStorage()
useImpersonationStore(pinia).initFromStorage()

initTheme()

const AppPreset = definePreset(Aura, {
  semantic: {
    primary: {
      50: '{blue.50}',
      100: '{blue.100}',
      200: '{blue.200}',
      300: '{blue.300}',
      400: '{blue.400}',
      500: '{blue.500}',
      600: '{blue.600}',
      700: '{blue.700}',
      800: '{blue.800}',
      900: '{blue.900}',
      950: '{blue.950}',
    },
  },
})

app.use(PrimeVue, {
  theme: {
    preset: AppPreset,
    options: { darkModeSelector: ':root[data-theme="dark"]' },
  },
})

app.mount('#app')