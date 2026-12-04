<script setup>
import { ref, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import Toast from 'primevue/toast'
import DialogHandler from '@/Helpers/DialogHandler'
import { useUserStore } from '@/stores/UserStore'
import echo from '@/Helpers/echo'

const router = useRouter()
const dialogHandler = new DialogHandler()
const userStore = useUserStore()

const estacionHash = ref(localStorage.getItem('estacion_hash')?.trim() || '')
const estado = ref('esperando')
const mensajeEstado = ref('Acerca tu tarjeta al lector para iniciar sesión')
const conectadoWs = ref(false)
let resetTimer = null
let canalActual = null

const onAutorizacionRecibida = (data) => {
    clearTimeout(resetTimer)
    estado.value = 'autorizado'
    mensajeEstado.value = `Bienvenido, ${data.nombre_usuario}`
    userStore.createUserData(data)
    dialogHandler.showSuccess('Acceso autorizado')

    setTimeout(() => {
        router.push({ name: 'dashboard' })
    }, 600)
}

const onAutorizacionDenegada = (mensaje = 'Tarjeta no autorizada') => {
    clearTimeout(resetTimer)
    estado.value = 'denegado'
    mensajeEstado.value = mensaje
    dialogHandler.showError(mensaje)

    resetTimer = setTimeout(() => {
        estado.value = 'esperando'
        mensajeEstado.value = 'Acerca tu tarjeta al lector para iniciar sesión'
    }, 2500)
}

onMounted(() => {
    if (!estacionHash.value) {
        estado.value = 'denegado'
        mensajeEstado.value = 'Estación no configurada en este equipo (falta estacion_hash)'
        return
    }

    echo.connector.pusher.connection.bind('connected', () => {
        conectadoWs.value = true
    })

    echo.connector.pusher.connection.bind('disconnected', () => {
        conectadoWs.value = false
    })

    if (echo.connector.pusher.connection.state === 'connected') {
        conectadoWs.value = true
    }

    canalActual = `rfid-login.${estacionHash.value}`

    echo.channel(canalActual).listen('.rfid.scanned', (e) => {
        if (e.estacion_hash && e.estacion_hash !== estacionHash.value) {
            return
        }

        if (e.autorizado) {
            onAutorizacionRecibida(e.data)
        } else {
            onAutorizacionDenegada('Tarjeta no autorizada')
        }
    })
})

onUnmounted(() => {
    clearTimeout(resetTimer)
    if (canalActual) {
        echo.leave(canalActual)
    }
})
</script>

<template>
    <div>
        <Toast />

        <div class="relative min-h-screen flex items-center justify-center bg-[#090D16] text-slate-100 p-4 overflow-hidden">
            <div :class="[
                'pointer-events-none absolute h-[420px] w-[420px] rounded-full blur-[120px] transition-colors duration-500 opacity-20',
                estado === 'denegado' ? 'bg-rose-500' : 'bg-emerald-500'
            ]"></div>

            <div class="relative w-full max-w-md bg-[#111827]/95 backdrop-blur-xl rounded-3xl shadow-2xl shadow-black/60 border border-slate-800/90 overflow-hidden">
                <div class="px-6 py-4 bg-[#0F1624] border-b border-slate-800/80 flex items-center justify-between">
                    <div class="flex items-center gap-2 text-xs font-semibold text-slate-400">
                        <i class="pi pi-lock text-slate-500"></i>
                        <span>Terminal bloqueada</span>
                    </div>

                    <span :class="[
                        'inline-flex items-center gap-1.5 text-[11px] font-semibold px-2.5 py-1 rounded-full border transition-colors',
                        conectadoWs
                            ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20'
                            : 'bg-amber-500/10 text-amber-400 border-amber-500/20'
                    ]">
                        <span :class="[
                            'h-1.5 w-1.5 rounded-full',
                            conectadoWs ? 'bg-emerald-400 animate-pulse shadow-[0_0_6px_rgba(52,211,153,0.8)]' : 'bg-amber-400'
                        ]"></span>
                        {{ conectadoWs ? 'Lector en línea' : 'Conectando...' }}
                    </span>
                </div>

                <div class="px-8 py-14 flex flex-col items-center text-center">
                    <div class="relative flex items-center justify-center mb-9">
                        <span v-if="estado === 'esperando' && conectadoWs"
                            class="absolute h-32 w-32 rounded-full bg-emerald-500/15 animate-ping"></span>

                        <span :class="[
                            'absolute h-28 w-28 rounded-full transition-colors duration-300',
                            estado === 'esperando' && 'bg-emerald-500/10',
                            estado === 'autorizado' && 'bg-emerald-500/20',
                            estado === 'denegado' && 'bg-rose-500/20'
                        ]"></span>

                        <div :class="[
                            'relative h-22 w-22 rounded-3xl flex items-center justify-center border-2 transition-all duration-300 shadow-xl',
                            estado === 'esperando' && 'bg-[#0F1624] border-emerald-500/40 text-emerald-400 shadow-emerald-950/50',
                            estado === 'autorizado' && 'bg-emerald-500 border-emerald-400 text-slate-950 scale-105 shadow-emerald-500/30',
                            estado === 'denegado' && 'bg-rose-500 border-rose-400 text-white shadow-rose-500/30'
                        ]">
                            <i :class="[
                                'pi text-3xl',
                                estado === 'esperando' && 'pi-id-card',
                                estado === 'autorizado' && 'pi-check',
                                estado === 'denegado' && 'pi-times'
                            ]"></i>
                        </div>
                    </div>

                    <h1 :class="[
                        'text-2xl font-extrabold tracking-tight transition-colors',
                        estado === 'denegado' ? 'text-rose-400' : estado === 'autorizado' ? 'text-emerald-400' : 'text-white'
                    ]">
                        {{ estado === 'autorizado' ? 'Acceso concedido' : estado === 'denegado' ? 'Acceso denegado' : 'Esperando autorización' }}
                    </h1>

                    <p :class="[
                        'text-sm mt-2 max-w-xs leading-relaxed font-medium transition-colors',
                        estado === 'denegado' ? 'text-rose-300/90' : estado === 'autorizado' ? 'text-emerald-300/90' : 'text-slate-400'
                    ]">
                        {{ mensajeEstado }}
                    </p>
                </div>

                <div class="px-6 py-4 bg-[#0F1624]/80 border-t border-slate-800/80 flex items-center justify-center gap-2 text-xs font-medium text-slate-500">
                    <i class="pi pi-shield text-emerald-500"></i>
                    <span>Autenticación exclusiva por tarjeta RFID</span>
                </div>
            </div>
        </div>
    </div>
</template>