<script setup>
import { ref, computed, onMounted } from 'vue'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputNumber from 'primevue/inputnumber'
import InputText from 'primevue/inputtext'
import Toast from 'primevue/toast'
import DialogHandler from '@/Helpers/DialogHandler'
import TurnoCajaService from '@/Services/TurnoCajaService'
import { showConfirmDialog } from '@/Helpers/Dialogs'

const dialogHandler = new DialogHandler()

const turnoActual = ref(null)
const historialCortes = ref([])
const loading = ref(false)
const abriendo = ref(false)
const cerrando = ref(false)
const corteDialogVisible = ref(false)

const montoInicial = ref(0)

// Entradas y salidas de efectivo del turno
const movimientosCaja = ref([])
const movDialogVisible = ref(false)
const guardandoMov = ref(false)
const movForm = ref({ tipo: 'SALIDA', monto: null, concepto: '' })
const conceptosRapidos = {
    SALIDA: ['Retiro a caja fuerte', 'Pago a proveedor', 'Gasto de limpieza', 'Papelería'],
    ENTRADA: ['Cambio adicional', 'Reposición de fondo']
}

const corteForm = ref({
    monto_contado: 0,
    observaciones_cierre: ''
})

const totalVendidoCortes = computed(() => {
    return historialCortes.value.reduce((acc, c) => acc + (Number(c.ventas_totales) || 0), 0)
})

const totalVentasCountCortes = computed(() => {
    return historialCortes.value.reduce((acc, c) => acc + (Number(c.cantidad_ventas) || 0), 0)
})

const diferenciaNetaCortes = computed(() => {
    return historialCortes.value.reduce((acc, c) => acc + (Number(c.diferencia) || 0), 0)
})

const ticketPromedioCortes = computed(() => {
    if (!totalVentasCountCortes.value) return 0
    return totalVendidoCortes.value / totalVentasCountCortes.value
})

const resumenConteoCortes = computed(() => {
    let exactos = 0
    let sobrantes = 0
    let faltantes = 0

    for (const c of historialCortes.value) {
        const dif = Number(c.diferencia) || 0
        if (dif === 0) exactos++
        else if (dif > 0) sobrantes++
        else faltantes++
    }

    return { exactos, sobrantes, faltantes }
})

const diferenciaEnVivo = computed(() => {
    if (!turnoActual.value) return 0
    const contado = Number(corteForm.value.monto_contado) || 0
    const esperado = Number(turnoActual.value.monto_esperado) || 0
    return contado - esperado
})

const loadCajaData = async () => {
    loading.value = true
    try {
        const [actualRes, histRes] = await Promise.all([
            TurnoCajaService.actual(),
            TurnoCajaService.historial()
        ])
        turnoActual.value = actualRes.data.dataset || null
        historialCortes.value = histRes.data.dataset || []

        if (turnoActual.value) {
            const movRes = await TurnoCajaService.movimientos(turnoActual.value.turno_id)
            movimientosCaja.value = movRes.data.dataset || []
        } else {
            movimientosCaja.value = []
        }
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        loading.value = false
    }
}

const abrirTurno = async () => {
    if (montoInicial.value === null || Number(montoInicial.value) < 0) {
        dialogHandler.showError('El fondo inicial no puede ser negativo')
        return
    }

    abriendo.value = true
    try {
        await TurnoCajaService.abrir({
            monto_inicial: Number(montoInicial.value)
        })
        dialogHandler.showSuccess('Turno abierto correctamente')
        montoInicial.value = 0
        await loadCajaData()
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        abriendo.value = false
    }
}

const abrirMovimiento = (tipo) => {
    movForm.value = { tipo, monto: null, concepto: '' }
    movDialogVisible.value = true
}

const guardarMovimiento = async () => {
    if (!movForm.value.monto || Number(movForm.value.monto) <= 0) {
        dialogHandler.showError('Captura un monto mayor a cero')
        return
    }
    if ((movForm.value.concepto?.trim().length || 0) < 3) {
        dialogHandler.showError('Describe el motivo del movimiento')
        return
    }

    guardandoMov.value = true
    try {
        await TurnoCajaService.registrarMovimiento({
            tipo: movForm.value.tipo,
            monto: Number(movForm.value.monto),
            concepto: movForm.value.concepto.trim()
        })
        dialogHandler.showSuccess(movForm.value.tipo === 'SALIDA' ? 'Salida de efectivo registrada' : 'Entrada de efectivo registrada')
        movDialogVisible.value = false
        await loadCajaData()
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        guardandoMov.value = false
    }
}

const abrirModalCorte = () => {
    if (!turnoActual.value) return
    corteForm.value = {
        monto_contado: Number(turnoActual.value.monto_esperado) || 0,
        observaciones_cierre: ''
    }
    corteDialogVisible.value = true
}

const ajustarMontoContado = (delta) => {
    const actual = Number(corteForm.value.monto_contado) || 0
    corteForm.value.monto_contado = Math.max(0, actual + delta)
}

const igualarEsperado = () => {
    if (!turnoActual.value) return
    corteForm.value.monto_contado = Number(turnoActual.value.monto_esperado) || 0
}

const imprimirCorte = (corte) => {
    if (!corte) return

    const dif = Number(corte.diferencia) || 0
    const estadoDif = dif === 0 ? 'CUADRA' : dif > 0 ? 'SOBRANTE' : 'FALTANTE'
    const cantVentas = Number(corte.cantidad_ventas) || 0
    const ventasTot = Number(corte.ventas_totales) || 0
    const ticketProm = cantVentas > 0 ? ventasTot / cantVentas : 0

    const win = window.open('', '_blank', 'width=400,height=660')
    if (!win) {
        dialogHandler.showError('Permite las ventanas emergentes para imprimir el corte')
        return
    }

    win.document.write(`
        <html>
        <head>
            <title>Corte de Caja #${corte.turno_id}</title>
            <style>
                body { font-family: monospace; width: 290px; margin: 0 auto; padding: 14px; font-size: 12px; color: #000; }
                h2 { text-align: center; margin: 0 0 4px 0; font-size: 16px; }
                .center { text-align: center; }
                .line { border-top: 1px dashed #000; margin: 8px 0; }
                table { width: 100%; border-collapse: collapse; }
                td { padding: 3px 0; vertical-align: top; }
                .right { text-align: right; }
                .bold { font-weight: bold; }
                .obs { margin-top: 6px; font-size: 11px; word-break: break-word; }
            </style>
        </head>
        <body>
            <h2>CORTE DE CAJA</h2>
            <div class="center bold">Turno #${corte.turno_id}</div>
            ${corte.usuario ? `<div class="center">Cajero: ${corte.usuario}</div>` : ''}
            ${corte.almacen ? `<div class="center">Almacén: ${corte.almacen}</div>` : ''}
            <div class="line"></div>
            <table>
                <tr><td>Apertura:</td><td class="right">${formatDate(corte.fecha_apertura)}</td></tr>
                <tr><td>Cierre:</td><td class="right">${formatDate(corte.fecha_cierre)}</td></tr>
                <tr><td>Ventas:</td><td class="right">${cantVentas}</td></tr>
                <tr><td>Ticket prom.:</td><td class="right">${formatCurrency(ticketProm)}</td></tr>
            </table>
            <div class="line"></div>
            <table>
                <tr><td>Ventas totales</td><td class="right">${formatCurrency(corte.ventas_totales)}</td></tr>
                <tr><td>&nbsp;Tarjeta</td><td class="right">${formatCurrency(corte.tarjeta_ventas)}</td></tr>
                <tr><td>&nbsp;Transferencia</td><td class="right">${formatCurrency(corte.transferencia_ventas)}</td></tr>
                <tr><td>&nbsp;Efectivo</td><td class="right">${formatCurrency(corte.efectivo_ventas)}</td></tr>
                ${Number(corte.cantidad_canceladas) > 0 ? `<tr><td>Canceladas</td><td class="right">${corte.cantidad_canceladas}</td></tr>` : ''}
            </table>
            <div class="line"></div>
            <table>
                <tr><td>Fondo inicial</td><td class="right">${formatCurrency(corte.monto_inicial)}</td></tr>
                <tr><td>+ Ventas en efectivo</td><td class="right">${formatCurrency(corte.efectivo_ventas)}</td></tr>
                <tr><td>+ Entradas</td><td class="right">${formatCurrency(corte.entradas_efectivo)}</td></tr>
                <tr><td>- Salidas</td><td class="right">${formatCurrency(corte.salidas_efectivo)}</td></tr>
                <tr class="bold"><td>Efectivo esperado</td><td class="right">${formatCurrency(corte.monto_esperado)}</td></tr>
                <tr class="bold"><td>Efectivo contado</td><td class="right">${formatCurrency(corte.monto_contado)}</td></tr>
                <tr class="bold"><td>Diferencia (${estadoDif})</td><td class="right">${dif >= 0 ? '+' : ''}${formatCurrency(dif)}</td></tr>
            </table>
            ${corte.observaciones_cierre ? `<div class="line"></div><div class="obs"><strong>Notas:</strong> ${corte.observaciones_cierre}</div>` : ''}
            <div class="line"></div>
            <div class="center">Comprobante de cierre de turno</div>
        </body>
        </html>
    `)
    win.document.close()
    win.focus()
    win.print()
    win.close()
}

const confirmarCorte = async () => {
    if (!turnoActual.value) return
    if (corteForm.value.monto_contado === null || Number(corteForm.value.monto_contado) < 0) {
        dialogHandler.showError('Ingresa un monto contado válido')
        return
    }

    const ok = await showConfirmDialog(
        'Cerrar turno y guardar corte',
        'Una vez cerrado el turno no se podrán agregar más ventas a este corte. ¿Continuar?'
    )
    if (!ok) return

    cerrando.value = true
    try {
        const res = await TurnoCajaService.cerrar({
            turno_id: turnoActual.value.turno_id,
            monto_contado: Number(corteForm.value.monto_contado),
            observaciones_cierre: corteForm.value.observaciones_cierre?.trim() || null
        })
        const corteGuardado = res.data.dataset
        dialogHandler.showSuccess('Corte de caja guardado correctamente')
        corteDialogVisible.value = false
        await loadCajaData()

        if (corteGuardado) {
            const imprimir = await showConfirmDialog(
                'Imprimir corte',
                `¿Deseas imprimir el comprobante del corte #${corteGuardado.turno_id}?`,
                'Imprimir',
                'No imprimir'
            )
            if (imprimir) {
                imprimirCorte(corteGuardado)
            }
        }
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        cerrando.value = false
    }
}

const formatCurrency = (value) => {
    return Number(value || 0).toLocaleString('es-MX', { style: 'currency', currency: 'MXN' })
}

const formatDate = (value) => {
    if (!value) return '-'
    return new Date(String(value).replace(' ', 'T')).toLocaleString('es-MX', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    })
}

onMounted(loadCajaData)
</script>

<template>
    <div>
        <Toast />

        <div class="space-y-6">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <div>
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl font-bold text-white tracking-tight">
                            Turno y Corte de Caja
                        </h1>
                        <span :class="[
                            'text-xs font-semibold px-2.5 py-0.5 rounded-full border',
                            turnoActual
                                ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20'
                                : 'bg-slate-800 text-slate-400 border-slate-700'
                        ]">
                            {{ turnoActual ? `Turno #${turnoActual.turno_id} abierto` : 'Sin turno activo' }}
                        </span>
                    </div>
                    <p class="text-sm text-slate-400 mt-1">
                        Control persistente de turno, efectivo esperado, cálculos y registro histórico de cortes
                    </p>
                </div>

                <Button v-if="turnoActual" label="Realizar corte de caja" icon="pi pi-lock"
                    class="bg-emerald-600 hover:bg-emerald-500 border-none text-white shadow-lg shadow-emerald-950/50"
                    @click="abrirModalCorte" />
            </div>

            <!-- Estado del turno actual -->
            <div v-if="turnoActual"
                class="rounded-2xl border border-slate-800/80 bg-[#111827] p-5 shadow-lg shadow-black/20 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-800/80">
                    <div class="flex items-center gap-2.5">
                        <span class="h-2.5 w-2.5 rounded-full bg-emerald-400 animate-pulse"></span>
                        <span class="text-sm font-bold text-white">Turno activo #{{ turnoActual.turno_id }}</span>
                        <span class="text-xs text-slate-400">· Abierto el {{ formatDate(turnoActual.fecha_apertura) }}</span>
                    </div>
                    <span class="text-xs text-slate-400">
                        {{ turnoActual.cantidad_ventas }} venta(s) registrada(s)
                        <template v-if="turnoActual.cantidad_ventas > 0">
                            · Promedio {{ formatCurrency(turnoActual.ventas_totales / turnoActual.cantidad_ventas) }}
                        </template>
                    </span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 tabular-nums">
                    <div class="p-4 rounded-xl bg-[#090D16] border border-slate-800">
                        <span class="block text-xs font-semibold uppercase tracking-wider text-slate-400">Fondo inicial</span>
                        <span class="block text-xl font-bold text-slate-200 mt-1">
                            {{ formatCurrency(turnoActual.monto_inicial) }}
                        </span>
                    </div>

                    <div class="p-4 rounded-xl bg-[#090D16] border border-slate-800">
                        <span class="block text-xs font-semibold uppercase tracking-wider text-slate-400">Ventas del turno</span>
                        <span class="block text-xl font-bold text-emerald-400 mt-1">
                            {{ formatCurrency(turnoActual.ventas_totales) }}
                        </span>
                        <div class="mt-2 space-y-0.5 text-[11px] text-slate-400">
                            <div class="flex justify-between"><span>Efectivo</span><span class="text-slate-200">{{ formatCurrency(turnoActual.efectivo_ventas) }}</span></div>
                            <div class="flex justify-between"><span>Tarjeta</span><span class="text-slate-200">{{ formatCurrency(turnoActual.tarjeta_ventas) }}</span></div>
                            <div class="flex justify-between"><span>Transferencia</span><span class="text-slate-200">{{ formatCurrency(turnoActual.transferencia_ventas) }}</span></div>
                            <div v-if="turnoActual.cantidad_canceladas" class="flex justify-between text-rose-400">
                                <span>Canceladas</span><span>{{ turnoActual.cantidad_canceladas }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="p-4 rounded-xl bg-[#090D16] border border-slate-800">
                        <span class="block text-xs font-semibold uppercase tracking-wider text-slate-400">Movimientos de efectivo</span>
                        <div class="mt-2 space-y-1 text-sm">
                            <div class="flex justify-between"><span class="text-slate-400">Entradas</span><span class="font-semibold text-sky-400">+{{ formatCurrency(turnoActual.entradas_efectivo) }}</span></div>
                            <div class="flex justify-between"><span class="text-slate-400">Salidas</span><span class="font-semibold text-rose-400">-{{ formatCurrency(turnoActual.salidas_efectivo) }}</span></div>
                        </div>
                        <div class="flex gap-1.5 mt-3">
                            <button type="button" @click="abrirMovimiento('ENTRADA')"
                                class="flex-1 py-1.5 rounded-lg text-[11px] font-bold bg-sky-500/10 text-sky-400 border border-sky-500/20 hover:bg-sky-500/20 cursor-pointer">
                                <i class="pi pi-plus text-[9px]"></i> Entrada
                            </button>
                            <button type="button" @click="abrirMovimiento('SALIDA')"
                                class="flex-1 py-1.5 rounded-lg text-[11px] font-bold bg-rose-500/10 text-rose-400 border border-rose-500/20 hover:bg-rose-500/20 cursor-pointer">
                                <i class="pi pi-minus text-[9px]"></i> Retiro / gasto
                            </button>
                        </div>
                    </div>

                    <div class="p-4 rounded-xl bg-[#090D16] border border-emerald-500/30">
                        <span class="block text-xs font-semibold uppercase tracking-wider text-emerald-400">Efectivo esperado en caja</span>
                        <span class="block text-2xl font-black text-white mt-1">
                            {{ formatCurrency(turnoActual.monto_esperado) }}
                        </span>
                        <span class="block text-[11px] text-slate-500 mt-1">
                            Fondo + ventas en efectivo + entradas − salidas
                        </span>
                    </div>
                </div>

                <div v-if="movimientosCaja.length" class="rounded-xl border border-slate-800 overflow-hidden">
                    <table class="w-full text-xs">
                        <thead class="bg-[#0F1624] text-slate-400 uppercase tracking-wider">
                            <tr>
                                <th class="text-left px-3 py-2 font-semibold">Hora</th>
                                <th class="text-left px-3 py-2 font-semibold">Concepto</th>
                                <th class="text-left px-3 py-2 font-semibold">Usuario</th>
                                <th class="text-right px-3 py-2 font-semibold">Monto</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/80 tabular-nums">
                            <tr v-for="m in movimientosCaja" :key="m.movimiento_caja_id">
                                <td class="px-3 py-2 text-slate-400 whitespace-nowrap">{{ formatDate(m.fecha) }}</td>
                                <td class="px-3 py-2 text-slate-200">{{ m.concepto }}</td>
                                <td class="px-3 py-2 text-slate-400">{{ m.usuario }}</td>
                                <td :class="['px-3 py-2 text-right font-semibold', m.tipo === 'ENTRADA' ? 'text-sky-400' : 'text-rose-400']">
                                    {{ m.tipo === 'ENTRADA' ? '+' : '-' }}{{ formatCurrency(m.monto) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Apertura de turno si no hay uno activo -->
            <div v-else-if="!loading"
                class="rounded-2xl border border-slate-800/80 bg-[#111827] p-6 shadow-lg shadow-black/20">
                <div class="max-w-md space-y-4">
                    <div>
                        <h2 class="text-base font-bold text-white">Abrir turno de caja</h2>
                        <p class="text-xs text-slate-400 mt-0.5">
                            Captura el fondo inicial en efectivo para habilitar el cobro en el punto de venta
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                            Fondo inicial de caja
                        </label>
                        <InputNumber v-model="montoInicial" mode="currency" currency="MXN" locale="es-MX" :min="0"
                            class="w-full" inputClass="w-full" />
                    </div>

                    <Button label="Abrir turno" icon="pi pi-unlock" :loading="abriendo"
                        class="bg-emerald-600 hover:bg-emerald-500 border-none text-white"
                        @click="abrirTurno" />
                </div>
            </div>

            <!-- Cálculos y métricas acumuladas de cortes -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 tabular-nums">
                <div class="rounded-2xl border border-slate-800/80 bg-[#111827] p-4 flex items-center justify-between">
                    <div>
                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">Total vendido en cortes</span>
                        <p class="text-lg font-bold text-emerald-400 mt-0.5">{{ formatCurrency(totalVendidoCortes) }}</p>
                        <p class="text-[11px] text-slate-500 mt-0.5">{{ totalVentasCountCortes }} ventas en {{ historialCortes.length }} corte(s)</p>
                    </div>
                    <i class="pi pi-chart-line text-xl text-slate-600" />
                </div>

                <div class="rounded-2xl border border-slate-800/80 bg-[#111827] p-4 flex items-center justify-between">
                    <div>
                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">Ticket promedio</span>
                        <p class="text-lg font-bold text-slate-100 mt-0.5">{{ formatCurrency(ticketPromedioCortes) }}</p>
                        <p class="text-[11px] text-slate-500 mt-0.5">Por venta cerrada</p>
                    </div>
                    <i class="pi pi-tag text-xl text-slate-600" />
                </div>

                <div class="rounded-2xl border border-slate-800/80 bg-[#111827] p-4 flex items-center justify-between">
                    <div>
                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">Diferencia neta</span>
                        <p :class="[
                            'text-lg font-bold mt-0.5',
                            diferenciaNetaCortes === 0
                                ? 'text-slate-200'
                                : diferenciaNetaCortes > 0
                                    ? 'text-sky-400'
                                    : 'text-rose-400'
                        ]">
                            {{ diferenciaNetaCortes >= 0 ? '+' : '' }}{{ formatCurrency(diferenciaNetaCortes) }}
                        </p>
                        <p class="text-[11px] text-slate-500 mt-0.5">Acumulado histórico</p>
                    </div>
                    <i class="pi pi-calculator text-xl text-slate-600" />
                </div>

                <div class="rounded-2xl border border-slate-800/80 bg-[#111827] p-4 flex items-center justify-between">
                    <div>
                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">Balance de cortes</span>
                        <div class="flex items-center gap-2 mt-1 text-xs font-semibold">
                            <span class="text-emerald-400">{{ resumenConteoCortes.exactos }} exactos</span>
                            <span class="text-slate-600">·</span>
                            <span class="text-sky-400">{{ resumenConteoCortes.sobrantes }} sob.</span>
                            <span class="text-slate-600">·</span>
                            <span class="text-rose-400">{{ resumenConteoCortes.faltantes }} falt.</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-0.5">Estado de arqueos</p>
                    </div>
                    <i class="pi pi-check-square text-xl text-slate-600" />
                </div>
            </div>

            <!-- Historial de cortes -->
            <div class="rounded-2xl border border-slate-800/80 bg-[#111827] shadow-lg shadow-black/20 overflow-hidden">
                <DataTable :value="historialCortes" :loading="loading" responsiveLayout="scroll" paginator :rows="10"
                    :rowsPerPageOptions="[5, 10, 20, 50]">
                    <template #empty>
                        <div class="py-12 text-center text-slate-500 text-sm">
                            <i class="pi pi-inbox text-2xl mb-2 block text-slate-600"></i>
                            Aún no hay cortes de caja cerrados
                        </div>
                    </template>

                    <Column field="turno_id" header="Turno">
                        <template #body="{ data }">
                            <span class="font-mono text-xs font-bold text-slate-300">#{{ data.turno_id }}</span>
                        </template>
                    </Column>

                    <Column field="usuario" header="Cajero">
                        <template #body="{ data }">
                            <span class="text-sm text-slate-200">{{ data.usuario }}</span>
                        </template>
                    </Column>

                    <Column field="fecha_cierre" header="Cierre">
                        <template #body="{ data }">
                            <span class="text-xs text-slate-400 whitespace-nowrap">{{ formatDate(data.fecha_cierre) }}</span>
                        </template>
                    </Column>

                    <Column field="monto_inicial" header="Inicial">
                        <template #body="{ data }">
                            <span class="text-xs text-slate-300 tabular-nums">{{ formatCurrency(data.monto_inicial) }}</span>
                        </template>
                    </Column>

                    <Column field="ventas_totales" header="Ventas">
                        <template #body="{ data }">
                            <div class="tabular-nums">
                                <span class="text-xs font-bold text-emerald-400 block">{{ formatCurrency(data.ventas_totales) }}</span>
                                <span class="text-[10px] text-slate-500 block">{{ data.cantidad_ventas || 0 }} venta(s)</span>
                                <span v-if="Number(data.tarjeta_ventas) || Number(data.transferencia_ventas)" class="text-[10px] text-slate-500">
                                    Tarj. {{ formatCurrency(data.tarjeta_ventas) }} · Transf. {{ formatCurrency(data.transferencia_ventas) }}
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column field="monto_esperado" header="Esperado">
                        <template #body="{ data }">
                            <span class="text-xs font-semibold text-slate-200 tabular-nums">{{ formatCurrency(data.monto_esperado) }}</span>
                        </template>
                    </Column>

                    <Column field="monto_contado" header="Contado">
                        <template #body="{ data }">
                            <span class="text-xs font-semibold text-white tabular-nums">{{ formatCurrency(data.monto_contado) }}</span>
                        </template>
                    </Column>

                    <Column field="diferencia" header="Diferencia">
                        <template #body="{ data }">
                            <span :class="[
                                'text-xs font-bold px-2.5 py-1 rounded-full border tabular-nums',
                                Number(data.diferencia) === 0
                                    ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20'
                                    : Number(data.diferencia) > 0
                                        ? 'bg-sky-500/10 text-sky-400 border-sky-500/20'
                                        : 'bg-rose-500/10 text-rose-400 border-rose-500/20'
                            ]">
                                {{ Number(data.diferencia) >= 0 ? '+' : '' }}{{ formatCurrency(data.diferencia) }}
                            </span>
                        </template>
                    </Column>

                    <Column header="Imprimir" style="width: 90px">
                        <template #body="{ data }">
                            <Button icon="pi pi-print" rounded text severity="secondary"
                                v-tooltip.top="'Imprimir corte'" @click="imprimirCorte(data)" />
                        </template>
                    </Column>
                </DataTable>
            </div>
        </div>

        <!-- Modal de Corte de Caja -->
        <Dialog v-model:visible="corteDialogVisible" modal :closable="false" :style="{ width: '92vw', maxWidth: '460px' }">
            <template #header>
                <div class="flex items-center gap-3">
                    <div
                        class="h-10 w-10 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 flex items-center justify-center">
                        <i class="pi pi-calculator text-lg" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-white">Corte de caja · Turno #{{ turnoActual?.turno_id }}</h2>
                        <p class="text-xs text-slate-400">Captura el efectivo contado en caja</p>
                    </div>
                </div>
            </template>

            <div v-if="turnoActual" class="space-y-4 pt-2">
                <div class="bg-[#090D16] rounded-xl p-4 space-y-2 text-xs border border-slate-800 tabular-nums">
                    <div class="flex justify-between text-slate-400">
                        <span>Fondo inicial</span>
                        <span class="text-slate-200 font-semibold">{{ formatCurrency(turnoActual.monto_inicial) }}</span>
                    </div>
                    <div class="flex justify-between text-slate-400">
                        <span>Ventas en efectivo</span>
                        <span class="text-emerald-400 font-semibold">+{{ formatCurrency(turnoActual.efectivo_ventas) }}</span>
                    </div>
                    <div class="flex justify-between text-slate-400">
                        <span>Entradas de efectivo</span>
                        <span class="text-sky-400 font-semibold">+{{ formatCurrency(turnoActual.entradas_efectivo) }}</span>
                    </div>
                    <div class="flex justify-between text-slate-400">
                        <span>Salidas de efectivo</span>
                        <span class="text-rose-400 font-semibold">-{{ formatCurrency(turnoActual.salidas_efectivo) }}</span>
                    </div>
                    <div class="flex justify-between text-slate-500 text-[11px]">
                        <span>No entra en caja: tarjeta {{ formatCurrency(turnoActual.tarjeta_ventas) }} · transferencia {{ formatCurrency(turnoActual.transferencia_ventas) }}</span>
                    </div>
                    <div class="flex justify-between text-slate-200 font-bold pt-2 border-t border-slate-800 text-sm">
                        <span>Efectivo esperado</span>
                        <span>{{ formatCurrency(turnoActual.monto_esperado) }}</span>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        Efectivo contado en caja
                    </label>
                    <InputNumber v-model="corteForm.monto_contado" mode="currency" currency="MXN" locale="es-MX" :min="0"
                        class="w-full" inputClass="w-full" />

                    <div class="grid grid-cols-4 gap-1.5 mt-2">
                        <button type="button" @click="igualarEsperado"
                            class="py-1.5 px-2 rounded-lg text-[11px] font-bold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 hover:bg-emerald-500/20 transition-colors cursor-pointer">
                            Esperado
                        </button>
                        <button type="button" @click="ajustarMontoContado(50)"
                            class="py-1.5 px-2 rounded-lg text-[11px] font-bold bg-[#090D16] text-slate-300 border border-slate-800 hover:border-emerald-500/40 hover:text-emerald-400 transition-colors tabular-nums cursor-pointer">
                            +$50
                        </button>
                        <button type="button" @click="ajustarMontoContado(100)"
                            class="py-1.5 px-2 rounded-lg text-[11px] font-bold bg-[#090D16] text-slate-300 border border-slate-800 hover:border-emerald-500/40 hover:text-emerald-400 transition-colors tabular-nums cursor-pointer">
                            +$100
                        </button>
                        <button type="button" @click="ajustarMontoContado(200)"
                            class="py-1.5 px-2 rounded-lg text-[11px] font-bold bg-[#090D16] text-slate-300 border border-slate-800 hover:border-emerald-500/40 hover:text-emerald-400 transition-colors tabular-nums cursor-pointer">
                            +$200
                        </button>
                    </div>
                </div>

                <div class="flex items-center justify-between px-3.5 py-2.5 rounded-xl bg-[#090D16] border border-slate-800 text-xs tabular-nums">
                    <span class="text-slate-400 font-medium">Diferencia calculada</span>
                    <span :class="[
                        'font-bold text-sm',
                        diferenciaEnVivo === 0
                            ? 'text-emerald-400'
                            : diferenciaEnVivo > 0
                                ? 'text-sky-400'
                                : 'text-rose-400'
                    ]">
                        {{ diferenciaEnVivo >= 0 ? '+' : '' }}{{ formatCurrency(diferenciaEnVivo) }}
                        <span class="text-[11px] font-normal ml-1">
                            ({{ diferenciaEnVivo === 0 ? 'Cuadra' : diferenciaEnVivo > 0 ? 'Sobrante' : 'Faltante' }})
                        </span>
                    </span>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        Observaciones <span class="text-slate-500 normal-case font-normal">(opcional)</span>
                    </label>
                    <InputText v-model="corteForm.observaciones_cierre" class="w-full"
                        placeholder="Ej. Entrega de valores o notas del turno" maxlength="255" />
                </div>
            </div>

            <template #footer>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800 mt-2">
                    <Button label="Cancelar" text severity="secondary" @click="corteDialogVisible = false" />
                    <Button label="Guardar corte" icon="pi pi-check" :loading="cerrando"
                        class="bg-emerald-600 hover:bg-emerald-500 border-none text-white"
                        @click="confirmarCorte" />
                </div>
            </template>
        </Dialog>

        <!-- Entrada / salida de efectivo -->
        <Dialog v-model:visible="movDialogVisible" modal :closable="false" :style="{ width: '92vw', maxWidth: '420px' }">
            <template #header>
                <div class="flex items-center gap-3">
                    <div :class="[
                        'h-10 w-10 rounded-xl border flex items-center justify-center',
                        movForm.tipo === 'SALIDA' ? 'bg-rose-500/10 border-rose-500/20 text-rose-400' : 'bg-sky-500/10 border-sky-500/20 text-sky-400'
                    ]">
                        <i :class="[movForm.tipo === 'SALIDA' ? 'pi pi-arrow-up-right' : 'pi pi-arrow-down-left', 'text-lg']" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-white">
                            {{ movForm.tipo === 'SALIDA' ? 'Retiro o gasto de efectivo' : 'Entrada de efectivo' }}
                        </h2>
                        <p class="text-xs text-slate-400">
                            Disponible en caja: {{ formatCurrency(turnoActual?.monto_esperado) }}
                        </p>
                    </div>
                </div>
            </template>

            <div class="space-y-4 pt-2">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Monto</label>
                    <InputNumber v-model="movForm.monto" mode="currency" currency="MXN" locale="es-MX" :min="0"
                        class="w-full" inputClass="w-full" autofocus />
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Motivo</label>
                    <InputText v-model="movForm.concepto" class="w-full" maxlength="150"
                        placeholder="Ej. Pago al proveedor de refrescos" />
                    <div class="flex flex-wrap gap-1.5 mt-2">
                        <button v-for="c in conceptosRapidos[movForm.tipo]" :key="c" type="button" @click="movForm.concepto = c"
                            class="px-2 py-1 rounded-lg text-[11px] bg-[#090D16] text-slate-300 border border-slate-800 hover:border-emerald-500/40 cursor-pointer">
                            {{ c }}
                        </button>
                    </div>
                </div>
            </div>

            <template #footer>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800 mt-2">
                    <Button label="Cancelar" text severity="secondary" @click="movDialogVisible = false" />
                    <Button label="Registrar" icon="pi pi-check" :loading="guardandoMov"
                        class="bg-emerald-600 hover:bg-emerald-500 border-none text-white" @click="guardarMovimiento" />
                </div>
            </template>
        </Dialog>
    </div>
</template>