<script setup>
import { ref, computed, onMounted } from 'vue'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import ColumnGroup from 'primevue/columngroup'
import Row from 'primevue/row'
import Button from 'primevue/button'
import Toast from 'primevue/toast'
import DialogHandler from '@/Helpers/DialogHandler'
import ReporteService from '@/Services/ReporteService'
import ProductoService from '@/Services/ProductoService'
import AlmacenService from '@/Services/AlmacenService'
import { descargarArchivo, normalizarErrorBlob } from '@/Helpers/Archivos'

const dialogHandler = new DialogHandler()

const tipos = [
    { id: 'ventas_dia', label: 'Ventas por día', icon: 'pi pi-calendar', fechas: true },
    { id: 'ventas_producto', label: 'Ventas por producto', icon: 'pi pi-box', fechas: true },
    { id: 'cortes', label: 'Cortes de caja', icon: 'pi pi-calculator', fechas: true },
    { id: 'kardex', label: 'Kardex', icon: 'pi pi-list', fechas: true },
    { id: 'stock_bajo', label: 'Stock bajo', icon: 'pi pi-exclamation-triangle', fechas: false }
]

const fechaLocal = (d) => d.toLocaleDateString('en-CA')
const inicioMes = () => {
    const d = new Date()
    return fechaLocal(new Date(d.getFullYear(), d.getMonth(), 1))
}

const tipo = ref('ventas_dia')
const filtros = ref({ desde: inicioMes(), hasta: fechaLocal(new Date()), producto_id: null, almacen_id: null })
const reporte = ref(null)
const loading = ref(false)
const exportando = ref(false)
const productos = ref([])
const almacenes = ref([])

const tipoActual = computed(() => tipos.find(t => t.id === tipo.value))

const params = () => {
    const p = {}
    if (tipoActual.value.fechas) {
        p.desde = filtros.value.desde
        p.hasta = filtros.value.hasta
    }
    if (tipo.value === 'kardex') {
        p.producto_id = filtros.value.producto_id
        if (filtros.value.almacen_id) p.almacen_id = filtros.value.almacen_id
    }
    return p
}

const listoParaConsultar = computed(() => tipo.value !== 'kardex' || Boolean(filtros.value.producto_id))

const consultar = async () => {
    if (!listoParaConsultar.value) {
        reporte.value = null
        return
    }
    loading.value = true
    try {
        const res = await ReporteService.get(tipo.value, params())
        reporte.value = res.data.dataset
    } catch (e) {
        reporte.value = null
        dialogHandler.handleError(e)
    } finally {
        loading.value = false
    }
}

const exportar = async () => {
    exportando.value = true
    try {
        const res = await ReporteService.excel(tipo.value, params())
        const sufijo = tipoActual.value.fechas ? `_${filtros.value.desde}_${filtros.value.hasta}` : ''
        descargarArchivo(res.data, `${tipo.value}${sufijo}.xlsx`)
    } catch (e) {
        dialogHandler.handleError(await normalizarErrorBlob(e))
    } finally {
        exportando.value = false
    }
}

const cambiarTipo = (id) => {
    tipo.value = id
    reporte.value = null
    consultar()
}

const rangoRapido = (dias) => {
    const hasta = new Date()
    const desde = new Date()
    desde.setDate(hasta.getDate() - (dias - 1))
    filtros.value.desde = fechaLocal(desde)
    filtros.value.hasta = fechaLocal(hasta)
    consultar()
}

const formatCurrency = (v) => Number(v || 0).toLocaleString('es-MX', { style: 'currency', currency: 'MXN' })

const formatear = (valor, tipoCol) => {
    if (valor === null || valor === undefined || valor === '') return '—'
    switch (tipoCol) {
        case 'moneda': return formatCurrency(valor)
        case 'porcentaje': return `${Number(valor).toLocaleString('es-MX', { maximumFractionDigits: 2 })} %`
        case 'numero': return Number(valor).toLocaleString('es-MX')
        case 'fecha': {
            const s = String(valor)
            const d = new Date(s.length <= 10 ? `${s}T00:00:00` : s.replace(' ', 'T'))
            return s.length <= 10
                ? d.toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' })
                : d.toLocaleString('es-MX', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })
        }
        default: return valor
    }
}

const esNumerica = (tipoCol) => ['moneda', 'numero', 'porcentaje'].includes(tipoCol)

const claseValor = (col, valor) => {
    if (['utilidad', 'diferencia'].includes(col.field) && Number(valor) < 0) return 'text-rose-400 font-semibold'
    if (col.field === 'salida' && Number(valor) > 0) return 'text-rose-400'
    if (col.field === 'entrada' && Number(valor) > 0) return 'text-sky-400'
    if (['total', 'utilidad', 'saldo'].includes(col.field)) return 'text-white font-semibold'
    return 'text-slate-300'
}

// Tarjetas de resumen para los reportes de ventas
const tarjetas = computed(() => {
    const t = reporte.value?.totales
    if (!t) return []
    if (tipo.value === 'ventas_dia') {
        return [
            { label: 'Vendido', valor: formatCurrency(t.total), extra: `${t.ventas} ventas` },
            { label: 'Utilidad', valor: formatCurrency(t.utilidad), extra: t.total ? `${Math.round(t.utilidad / t.total * 1000) / 10}% de margen` : '' },
            { label: 'Descuentos', valor: formatCurrency(t.descuento), extra: `${t.canceladas} cancelada(s)` },
            { label: 'IVA incluido', valor: formatCurrency(t.iva), extra: `Efectivo ${formatCurrency(t.efectivo)}` }
        ]
    }
    if (tipo.value === 'ventas_producto') {
        return [
            { label: 'Vendido', valor: formatCurrency(t.total), extra: `${t.cantidad} unidades` },
            { label: 'Costo', valor: formatCurrency(t.costo), extra: '' },
            { label: 'Utilidad', valor: formatCurrency(t.utilidad), extra: `${t.margen}% de margen` }
        ]
    }
    if (tipo.value === 'kardex') {
        return [
            { label: 'Saldo inicial', valor: reporte.value.saldo_inicial, extra: reporte.value.producto },
            { label: 'Entradas', valor: t.entrada, extra: '' },
            { label: 'Salidas', valor: t.salida, extra: '' },
            { label: 'Saldo final', valor: t.saldo, extra: '' }
        ]
    }
    return []
})

onMounted(async () => {
    consultar()
    // Catálogos para el kardex; si el usuario no tiene permiso para verlos, el kardex lo indica
    const [prod, alm] = await Promise.allSettled([ProductoService.get(), AlmacenService.get()])
    if (prod.status === 'fulfilled') productos.value = prod.value.data.dataset || []
    if (alm.status === 'fulfilled') almacenes.value = alm.value.data.dataset || []
})
</script>

<template>
    <div>
        <Toast />

        <div class="space-y-6">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-white tracking-tight">Reportes</h1>
                    <p class="text-sm text-slate-400 mt-1">
                        Consulta en pantalla y exporta a Excel
                    </p>
                </div>

                <Button label="Exportar a Excel" icon="pi pi-file-excel" :loading="exportando"
                    :disabled="!reporte || !reporte.filas?.length"
                    class="bg-emerald-600 hover:bg-emerald-500 border-none text-white shadow-lg shadow-emerald-950/50"
                    @click="exportar" />
            </div>

            <div class="flex flex-wrap gap-1 bg-[#0F1624] border border-slate-800/80 p-1 rounded-xl w-fit">
                <button v-for="t in tipos" :key="t.id" type="button" @click="cambiarTipo(t.id)" :class="[
                    'px-3.5 py-2 rounded-lg text-xs font-semibold transition-all cursor-pointer inline-flex items-center gap-1.5',
                    tipo === t.id
                        ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/20'
                        : 'text-slate-400 hover:text-slate-200 border border-transparent'
                ]">
                    <i :class="[t.icon, 'text-[11px]']"></i>
                    {{ t.label }}
                </button>
            </div>

            <div class="flex flex-wrap items-end gap-2">
                <template v-if="tipoActual.fechas">
                    <div>
                        <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Desde</label>
                        <input v-model="filtros.desde" type="date"
                            class="bg-[#111827] border border-slate-800 text-slate-200 text-xs rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500" />
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Hasta</label>
                        <input v-model="filtros.hasta" type="date"
                            class="bg-[#111827] border border-slate-800 text-slate-200 text-xs rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500" />
                    </div>
                </template>

                <template v-if="tipo === 'kardex'">
                    <div>
                        <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Producto</label>
                        <select v-model="filtros.producto_id"
                            class="min-w-[220px] bg-[#111827] border border-slate-800 text-slate-200 text-xs rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                            <option :value="null">Selecciona un producto</option>
                            <option v-for="p in productos" :key="p.producto_id" :value="p.producto_id">{{ p.nombre }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Almacén</label>
                        <select v-model="filtros.almacen_id"
                            class="bg-[#111827] border border-slate-800 text-slate-200 text-xs rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                            <option :value="null">Todos</option>
                            <option v-for="a in almacenes" :key="a.almacen_id" :value="a.almacen_id">{{ a.nombre }}</option>
                        </select>
                    </div>
                </template>

                <Button label="Consultar" icon="pi pi-search" size="small" :loading="loading"
                    :disabled="!listoParaConsultar" outlined severity="secondary" @click="consultar" />

                <template v-if="tipoActual.fechas">
                    <Button label="Hoy" size="small" text severity="secondary" @click="rangoRapido(1)" />
                    <Button label="7 días" size="small" text severity="secondary" @click="rangoRapido(7)" />
                    <Button label="30 días" size="small" text severity="secondary" @click="rangoRapido(30)" />
                </template>
            </div>

            <div v-if="tipo === 'kardex' && !productos.length && !loading"
                class="p-4 rounded-2xl bg-amber-500/10 border border-amber-500/30 text-amber-300 text-xs">
                No se pudo cargar el catálogo de productos (requiere el permiso de Productos).
            </div>

            <div v-if="tarjetas.length" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 tabular-nums">
                <div v-for="t in tarjetas" :key="t.label" class="rounded-2xl border border-slate-800/80 bg-[#111827] p-4">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">{{ t.label }}</span>
                    <p class="text-lg font-bold text-white mt-0.5">{{ t.valor }}</p>
                    <p v-if="t.extra" class="text-[11px] text-slate-500 mt-0.5 truncate">{{ t.extra }}</p>
                </div>
            </div>

            <div class="rounded-2xl border border-slate-800/80 bg-[#111827] shadow-lg shadow-black/20 overflow-hidden">
                <DataTable :value="reporte?.filas || []" :loading="loading" responsiveLayout="scroll" paginator :rows="15"
                    :rowsPerPageOptions="[15, 30, 50, 100]" scrollable>
                    <template #empty>
                        <div class="py-12 text-center text-slate-500 text-sm">
                            <i class="pi pi-chart-bar text-2xl mb-2 block text-slate-600"></i>
                            {{ listoParaConsultar ? 'Sin datos para este periodo' : 'Selecciona un producto para ver su kardex' }}
                        </div>
                    </template>

                    <Column v-for="col in reporte?.columnas || []" :key="col.field" :field="col.field" :header="col.header"
                        sortable :headerClass="esNumerica(col.tipo) ? 'justify-end' : ''">
                        <template #body="{ data }">
                            <span :class="['text-xs tabular-nums whitespace-nowrap', claseValor(col, data[col.field]), esNumerica(col.tipo) ? 'block text-right' : '']">
                                {{ formatear(data[col.field], col.tipo) }}
                            </span>
                        </template>
                    </Column>

                    <ColumnGroup v-if="reporte?.filas?.length && reporte?.totales" type="footer">
                        <Row>
                            <Column v-for="(col, i) in reporte.columnas" :key="col.field"
                                :footer="i === 0 ? 'TOTAL' : (reporte.totales[col.field] !== undefined ? formatear(reporte.totales[col.field], col.tipo) : '')"
                                :footerClass="['text-xs font-bold tabular-nums', esNumerica(col.tipo) ? 'text-right' : ''].join(' ')" />
                        </Row>
                    </ColumnGroup>
                </DataTable>
            </div>
        </div>
    </div>
</template>
