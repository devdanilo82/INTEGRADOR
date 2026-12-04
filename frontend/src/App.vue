<script setup>
import { onMounted, onUnmounted, watch } from 'vue'
import { useRoute } from 'vue-router'
import Toast from 'primevue/toast'
import { setToastInstance } from '@/Helpers/ToastHelper.js'
import { useToast } from "primevue"
import DialogHandler from '@/Helpers/DialogHandler'
import echo from '@/Helpers/echo'
import { useUserStore } from './stores/UserStore'

const toast = useToast()
setToastInstance(toast)

const route = useRoute()
const dialogHandler = new DialogHandler()
const userStore = useUserStore()
userStore.loadUserData()

const TIEMPO_GRACIA_MS = 20 * 60 * 1000 // 20 minutos
const EVENTOS_ACTIVIDAD = [
    'pointerdown',
    'mousemove',
    'keydown',
    'wheel',
    'touchstart'
]

let logoutTimer = null
let canalPresencia = null
let estacionEscuchada = null
let actividadEscuchada = false

const limpiarTimer = () => {
    if (logoutTimer) {
        clearTimeout(logoutTimer)
        logoutTimer = null
    }
}

const tieneSesionActiva = () => {
    return Boolean(userStore.user?.isLogged || userStore.user?.token)
}

const cerrarSesionPorInactividad = () => {
    limpiarTimer()

    if (!tieneSesionActiva()) {
        return
    }

    dialogHandler.showWarn?.('Sesión cerrada por inactividad o ausencia en la estación')
    userStore.destroy()
}

const programarCierre = (forzarReinicio = false) => {
    if (!tieneSesionActiva()) {
        limpiarTimer()
        return
    }

    if (forzarReinicio) {
        limpiarTimer()
    }

    if (!logoutTimer) {
        logoutTimer = setTimeout(() => {
            cerrarSesionPorInactividad()
        }, TIEMPO_GRACIA_MS)
    }
}

const onSenalDeVida = () => {
    if (!tieneSesionActiva()) {
        return
    }
    programarCierre(true)
}

const registrarListenersActividad = () => {
    if (actividadEscuchada) {
        return
    }
    EVENTOS_ACTIVIDAD.forEach((evt) => {
        window.addEventListener(evt, onSenalDeVida, { passive: true })
    })
    actividadEscuchada = true
}

const removerListenersActividad = () => {
    if (!actividadEscuchada) {
        return
    }
    EVENTOS_ACTIVIDAD.forEach((evt) => {
        window.removeEventListener(evt, onSenalDeVida)
    })
    actividadEscuchada = false
}

const desconectarCanalPresencia = () => {
    if (canalPresencia) {
        echo.leave(canalPresencia)
        canalPresencia = null
        estacionEscuchada = null
    }
}

const conectarCanalPresencia = () => {
    const estacionHash = localStorage.getItem('estacion_hash')?.trim()

    if (!tieneSesionActiva()) {
        desconectarCanalPresencia()
        removerListenersActividad()
        limpiarTimer()
        return
    }

    registrarListenersActividad()
    programarCierre(false)

    if (!estacionHash) {
        desconectarCanalPresencia()
        return
    }

    if (estacionEscuchada === estacionHash && canalPresencia) {
        return
    }

    desconectarCanalPresencia()

    estacionEscuchada = estacionHash
    canalPresencia = `sensor-presencia.${estacionHash}`

    const channel = echo.channel(canalPresencia)

    channel.listen('.sensor.presencia', (e) => {
        if (e.estacion_hash && e.estacion_hash !== estacionHash) {
            return
        }

        const hayPresencia = Boolean(e.presencia)

        if (hayPresencia) {
            limpiarTimer()
        } else {
            programarCierre(false)
        }
    })

    channel.error?.(() => {
        programarCierre(false)
    })
}

watch(
    () => [userStore.user?.isLogged, userStore.user?.token, route.fullPath],
    () => {
        conectarCanalPresencia()
    }
)

onMounted(() => {
    conectarCanalPresencia()
})

onUnmounted(() => {
    desconectarCanalPresencia()
    removerListenersActividad()
    limpiarTimer()
})
</script>

<template>
  <Toast />
  <RouterView />
</template>

<style scoped>

</style>