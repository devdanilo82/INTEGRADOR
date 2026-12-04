import './assets/main.css'

import { createApp } from 'vue'
import { createPinia } from 'pinia'

import App from './App.vue'
import router from './router'

import PrimeVue from 'primevue/config'

import 'primeicons/primeicons.css'

import Aura from '@primeuix/themes/aura'
import { definePreset } from '@primeuix/themes'

import ToastService from 'primevue/toastservice'
import ConfirmationService from 'primevue/confirmationservice'

import axios from 'axios'
import env from './env'

import { getTheme } from './Helpers/theme'

axios.defaults.headers.common["Cache-Control"] = "no-cache"
axios.defaults.headers.common["Pragma"] = "no-cache"
axios.defaults.headers.common["Expires"] = "0"
axios.defaults.headers.common["API-KEY"] = 'ead5e7b8c8829e52fb3e42b5df39b565cd33f6c881903ffa9f2e4520bf32a3f3'
axios.defaults.baseURL = env.API_URL

const app = createApp(App)

app.use(createPinia())
app.use(router)
app.use(ToastService)
app.use(ConfirmationService)

const CustomAura = definePreset(Aura, {
    semantic: {
        colorScheme: {
            dark: {
                surface: {
                    0: '#ffffff',
                    50: '{slate.50}',
                    100: '{slate.100}',
                    200: '{slate.200}',
                    300: '{slate.300}',
                    400: '{slate.400}',
                    500: '{slate.500}',
                    600: '{slate.600}',
                    700: '{slate.700}',
                    800: '{slate.800}',
                    900: '#111827',
                    950: '#090D16'
                }
            }
        }
    },
    components: {
        datatable: {
            colorScheme: {
                dark: {
                    row: {
                        background: '#111827',
                        stripedBackground: '#111827'
                    }
                }
            }
        }
    }
})

app.use(PrimeVue, {
    theme: {
        preset: CustomAura,
        options: {
            darkModeSelector: '.dark'
        }
    }
})

app.mount('#app')
