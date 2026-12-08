<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Select from 'primevue/select'
import Chart from 'primevue/chart'
import Toast from 'primevue/toast'
import DialogHandler from '@/Helpers/DialogHandler'
import DashboardService from '@/Services/DashboardService'

const dialogHandler = new DialogHandler()
const router = useRouter()

const loading = ref(false)
const tabActiva = ref('ingresos')
const anioSeleccionado = ref(new Date().getFullYear())
const aniosDisponibles = ref([new Date().getFullYear()])

const resumen = ref({
    total_vendido: 0,
    cantidad_ventas: 0,
    ventas_hoy_total: 0,
    ventas_hoy_cantidad: 0,
    unidades_vendidas: 0,
    stock_total_almacenes: 0,
    total_cortes: 0,
    total_vendido_cortes: 0,
    diferencia_neta_cortes: 0,
    ventas_hoy_canceladas: 0,
    utilidad_total: 0,
    utilidad_hoy: 0,
    productos_stock_bajo: 0
})

const stockBajo = ref([])

const turnoActivo = ref(null)
const ventasPorMes = ref([])
const productosMasVendidos = ref([])
const ventasRecientes = ref([])
const cortesRecientes = ref([])
const ingresosRecientes = ref([])

const ticketPromedio = computed(() => {
    if (!resumen.value.cantidad_ventas) return 0
    return resumen.value.total_vendido / resumen.value.cantidad_ventas
})

const totalAnioSeleccionado = computed(() => {
    return ventasPorMes.value.reduce((acc, item) => acc + Number(item.total), 0)
})

const chartData = computed(() => ({
    labels: ventasPorMes.value.map(item => item.mes),
    datasets: [
        {
            label: `Ventas ${anioSeleccionado.value}`,
            data: ventasPorMes.value.map(item => item.total),
            backgroundColor: '#10b981',
            hoverBackgroundColor: '#34d399',
            borderRadius: 6,
            maxBarThickness: 32
        }
    ]
}))

const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { display: false },
        tooltip: {
            backgroundColor: '#0F1624',
            titleColor: '#f8fafc',
            bodyColor: '#cbd5e1',
            borderColor: '#1e293b',
            borderWidth: 1,
            padding: 10,
            callbacks: {
                label: (ctx) => {
                    const mes = ventasPorMes.value[ctx.dataIndex]
                    return ` ${formatCurrency(ctx.raw)} (${mes?.cantidad || 0} ventas)`
                }
            }
        }
    },
    scales: {
        x: {
            grid: { display: false },
            ticks: { color: '#94a3b8', font: { size: 12 } }
        },
        y: {
            beginAtZero: true,
            grid: { color: 'rgba(148, 163, 184, 0.08)' },
            ticks: {
                color: '#94a3b8',
                font: { size: 12 },
                callback: (val) => '$' + Number(val).toLocaleString('es-MX')
            }
        }
    }
}

const loadDashboard = async () => {
    loading.value = true
    try {
        const response = await DashboardService.get(anioSeleccionado.value)
        const data = response.data.dataset

        resumen.value = data.resumen
        stockBajo.value = data.stock_bajo || []
        turnoActivo.value = data.turno_activo || null
        aniosDisponibles.value = data.anios_disponibles
        anioSeleccionado.value = data.anio_actual
        ventasPorMes.value = data.ventas_por_mes
        productosMasVendidos.value = data.productos_mas_vendidos
        ventasRecientes.value = data.ventas_recientes
        cortesRecientes.value = data.cortes_recientes || []
        ingresosRecientes.value = data.ingresos_recientes
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        loading.value = false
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
        hour: '2-digit',
        minute: '2-digit'
    })
}

onMounted(loadDashboard)
</script>

<template>
    <div>
        <Toast />

        <div class="space-y-6">
            <!-- Estado rápido de turno y stock -->
            <div class="rounded-2xl border border-slate-800/80 bg-[#111827] px-5 py-4 shadow-lg shadow-black/20 flex flex-wrap items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <span :class="[
                        'h-2.5 w-2.5 rounded-full',
                        turnoActivo ? 'bg-emerald-400 animate-pulse' : 'bg-slate-600'
                    ]"></span>
                    <div class="text-xs sm:text-sm">
                        <span class="font-bold text-white">
                            {{ turnoActivo ? `Turno #${turnoActivo.turno_id} abierto` : 'Sin turno de caja abierto' }}
                        </span>
                        <span v-if="turnoActivo" class="text-slate-400 ml-2">
                            · {{ turnoActivo.nombre_usuario }} ({{ turnoActivo.almacen }}) · Ventas turno:
                            <strong class="text-emerald-400">{{ formatCurrency(turnoActivo.ventas_totales) }}</strong>
                        </span>
                        <span v-else class="text-slate-400 ml-2">
                            · {{ resumen.total_cortes }} corte(s) cerrados ({{ formatCurrency(resumen.total_vendido_cortes) }})
                        </span>
                    </div>
                </div>

                <div class="text-xs text-slate-400">
                    Stock total en almacenes:
                    <span class="font-semibold text-slate-200">{{ resumen.stock_total_almacenes }} uds.</span>
                </div>
            </div>

            <!-- Alerta de stock mínimo -->
            <div v-if="stockBajo.length"
                class="rounded-2xl border border-amber-500/30 bg-amber-500/5 px-5 py-4 shadow-lg shadow-black/20">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                    <div class="flex items-center gap-2.5">
                        <i class="pi pi-exclamation-triangle text-amber-400"></i>
                        <span class="text-sm font-bold text-amber-300">
                            {{ resumen.productos_stock_bajo }} producto(s) en o por debajo del stock mínimo
                        </span>
                    </div>
                    <button type="button" @click="router.push({ name: 'reportes' })"
                        class="text-xs font-semibold text-amber-300 hover:text-amber-200 cursor-pointer">
                        Ver reporte completo →
                    </button>
                </div>
                <div class="flex flex-wrap gap-2">
                    <span v-for="p in stockBajo" :key="p.producto_id" :class="[
                        'text-xs font-medium px-2.5 py-1 rounded-lg border',
                        p.stock <= 0
                            ? 'bg-rose-500/10 text-rose-300 border-rose-500/30'
                            : 'bg-[#111827] text-slate-200 border-amber-500/20'
                    ]">
                        {{ p.nombre }}:
                        <strong>{{ p.stock }}</strong>
                        <span class="text-slate-500">/ mín. {{ p.stock_minimo }}</span>
                    </span>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="rounded-2xl border border-slate-800/80 bg-[#111827] p-5 shadow-lg shadow-black/20">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Ventas totales</span>
                        <div class="h-9 w-9 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 flex items-center justify-center">
                            <i class="pi pi-wallet text-sm"></i>
                        </div>
                    </div>
                    <p class="text-2xl font-bold text-white mt-3">{{ formatCurrency(resumen.total_vendido) }}</p>
                    <p class="text-xs text-slate-500 mt-1">
                        {{ resumen.cantidad_ventas }} operaciones · Utilidad
                        <span :class="resumen.utilidad_total < 0 ? 'text-rose-400' : 'text-emerald-400'">{{ formatCurrency(resumen.utilidad_total) }}</span>
                    </p>
                </div>

                <div class="rounded-2xl border border-slate-800/80 bg-[#111827] p-5 shadow-lg shadow-black/20">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Ventas hoy</span>
                        <div class="h-9 w-9 rounded-xl bg-sky-500/10 border border-sky-500/20 text-sky-400 flex items-center justify-center">
                            <i class="pi pi-calendar text-sm"></i>
                        </div>
                    </div>
                    <p class="text-2xl font-bold text-emerald-400 mt-3">{{ formatCurrency(resumen.ventas_hoy_total) }}</p>
                    <p class="text-xs text-slate-500 mt-1">
                        {{ resumen.ventas_hoy_cantidad }} ventas · Utilidad {{ formatCurrency(resumen.utilidad_hoy) }}
                        <span v-if="resumen.ventas_hoy_canceladas" class="text-rose-400">· {{ resumen.ventas_hoy_canceladas }} cancelada(s)</span>
                    </p>
                </div>

                <div class="rounded-2xl border border-slate-800/80 bg-[#111827] p-5 shadow-lg shadow-black/20">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Unidades vendidas</span>
                        <div class="h-9 w-9 rounded-xl bg-violet-500/10 border border-violet-500/20 text-violet-400 flex items-center justify-center">
                            <i class="pi pi-shopping-bag text-sm"></i>
                        </div>
                    </div>
                    <p class="text-2xl font-bold text-white mt-3">{{ resumen.unidades_vendidas }}</p>
                    <p class="text-xs text-slate-500 mt-1">Artículos en total</p>
                </div>

                <div class="rounded-2xl border border-slate-800/80 bg-[#111827] p-5 shadow-lg shadow-black/20">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Ticket promedio</span>
                        <div class="h-9 w-9 rounded-xl bg-amber-500/10 border border-amber-500/20 text-amber-400 flex items-center justify-center">
                            <i class="pi pi-chart-line text-sm"></i>
                        </div>
                    </div>
                    <p class="text-2xl font-bold text-white mt-3">{{ formatCurrency(ticketPromedio) }}</p>
                    <p class="text-xs text-slate-500 mt-1">Por venta</p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <div class="lg:col-span-8 rounded-2xl border border-slate-800/80 bg-[#111827] p-6 shadow-lg shadow-black/20">
                    <div class="flex justify-between items-center mb-6">
                        <div>
                            <h2 class="text-base font-bold text-white">Ventas por año</h2>
                            <p class="text-xs text-slate-400 mt-0.5">
                                Total {{ anioSeleccionado }}:
                                <span class="font-semibold text-emerald-400">{{ formatCurrency(totalAnioSeleccionado) }}</span>
                            </p>
                        </div>

                        <Select v-model="anioSeleccionado" :options="aniosDisponibles" class="w-28" @change="loadDashboard" />
                    </div>

                    <div class="h-64">
                        <Chart type="bar" :data="chartData" :options="chartOptions" class="h-full" />
                    </div>
                </div>

                <div class="lg:col-span-4 rounded-2xl border border-slate-800/80 bg-[#111827] p-6 shadow-lg shadow-black/20 flex flex-col">
                    <div class="mb-4">
                        <h2 class="text-base font-bold text-white">Más vendidos</h2>
                        <p class="text-xs text-slate-400 mt-0.5">Top 5 productos</p>
                    </div>

                    <div v-if="productosMasVendidos.length" class="divide-y divide-slate-800/80 flex-1">
                        <div v-for="(prod, index) in productosMasVendidos" :key="prod.producto_id"
                            class="py-3 first:pt-0 last:pb-0 flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3 min-w-0">
                                <span :class="[
                                    'h-7 w-7 shrink-0 rounded-lg flex items-center justify-center text-xs font-bold',
                                    index === 0
                                        ? 'bg-emerald-500/20 text-emerald-400 border border-emerald-500/30'
                                        : 'bg-slate-800/80 text-slate-400'
                                ]">
                                    #{{ index + 1 }}
                                </span>
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-slate-200 truncate">{{ prod.nombre_producto }}</p>
                                    <p class="text-xs text-slate-500">{{ formatCurrency(prod.total_ingresos) }}</p>
                                </div>
                            </div>

                            <span class="shrink-0 text-xs font-semibold px-2.5 py-1 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                                {{ prod.total_cantidad }} uds.
                            </span>
                        </div>
                    </div>

                    <div v-else class="flex-1 flex items-center justify-center text-slate-500 text-sm py-8">
                        Sin ventas registradas
                    </div>
                </div>
            </div>

            <div class="rounded-2xl border border-slate-800/80 bg-[#111827] shadow-lg shadow-black/20 overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-800/80 flex flex-wrap justify-between items-center gap-3">
                    <div class="inline-flex rounded-xl bg-[#090D16] p-1 border border-slate-800/80">
                        <button type="button" @click="tabActiva = 'ingresos'" :class="[
                            'px-4 py-1.5 text-xs font-semibold rounded-lg transition-all cursor-pointer',
                            tabActiva === 'ingresos'
                                ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/20 shadow-sm'
                                : 'text-slate-400 hover:text-slate-200 border border-transparent'
                        ]">
                            Ingresos RFID
                        </button>
                        <button type="button" @click="tabActiva = 'ventas'" :class="[
                            'px-4 py-1.5 text-xs font-semibold rounded-lg transition-all cursor-pointer',
                            tabActiva === 'ventas'
                                ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/20 shadow-sm'
                                : 'text-slate-400 hover:text-slate-200 border border-transparent'
                        ]">
                            Ventas recientes
                        </button>
                        <button type="button" @click="tabActiva = 'cortes'" :class="[
                            'px-4 py-1.5 text-xs font-semibold rounded-lg transition-all cursor-pointer',
                            tabActiva === 'cortes'
                                ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/20 shadow-sm'
                                : 'text-slate-400 hover:text-slate-200 border border-transparent'
                        ]">
                            Cortes de caja
                        </button>
                    </div>

                    <span class="text-xs text-slate-500">Últimos 10 registros</span>
                </div>

                <DataTable v-if="tabActiva === 'ingresos'" :value="ingresosRecientes" :loading="loading" stripedRows responsiveLayout="scroll">
                    <Column field="nombre_usuario" header="Usuario">
                        <template #body="{ data }">
                            <span v-if="data.nombre_usuario" class="text-sm font-medium text-slate-200">
                                {{ data.nombre_usuario }}
                            </span>
                            <span v-else class="text-xs text-slate-500 italic">Desconocido</span>
                        </template>
                    </Column>

                    <Column field="uid" header="UID">
                        <template #body="{ data }">
                            <span class="text-xs font-mono text-slate-300 bg-slate-900 border border-slate-800 px-2.5 py-1 rounded-md">
                                {{ data.uid }}
                            </span>
                        </template>
                    </Column>

                    <Column field="autorizado" header="Estado">
                        <template #body="{ data }">
                            <span :class="[
                                'text-xs font-semibold px-2.5 py-1 rounded-full border',
                                data.autorizado
                                    ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20'
                                    : 'bg-rose-500/10 text-rose-400 border-rose-500/20'
                            ]">
                                {{ data.autorizado ? 'Autorizado' : 'Denegado' }}
                            </span>
                        </template>
                    </Column>

                    <Column field="created_at" header="Fecha">
                        <template #body="{ data }">
                            <span class="text-xs text-slate-400">{{ formatDate(data.created_at) }}</span>
                        </template>
                    </Column>
                </DataTable>

                <DataTable v-else-if="tabActiva === 'ventas'" :value="ventasRecientes" :loading="loading" stripedRows responsiveLayout="scroll">
                    <Column field="venta_id" header="Folio">
                        <template #body="{ data }">
                            <span class="font-mono text-xs font-semibold text-slate-300 bg-slate-900 border border-slate-800 px-2 py-1 rounded-md">
                                #{{ data.venta_id }}
                            </span>
                        </template>
                    </Column>

                    <Column field="nombre_usuario" header="Cajero">
                        <template #body="{ data }">
                            <span class="text-sm font-medium text-slate-200">{{ data.nombre_usuario || 'Sistema' }}</span>
                        </template>
                    </Column>

                    <Column field="articulos" header="Artículos">
                        <template #body="{ data }">
                            <span class="text-sm text-slate-400">{{ data.articulos }} uds.</span>
                        </template>
                    </Column>

                    <Column field="total" header="Total">
                        <template #body="{ data }">
                            <span :class="['text-sm font-bold', data.estado === 'CANCELADA' ? 'text-slate-500 line-through' : 'text-emerald-400']">
                                {{ formatCurrency(data.total) }}
                            </span>
                            <span v-if="data.estado === 'CANCELADA'" class="ml-2 text-[10px] font-semibold text-rose-400">CANCELADA</span>
                        </template>
                    </Column>

                    <Column field="fecha" header="Fecha">
                        <template #body="{ data }">
                            <span class="text-xs text-slate-400">{{ formatDate(data.fecha) }}</span>
                        </template>
                    </Column>
                </DataTable>

                <DataTable v-else :value="cortesRecientes" :loading="loading" stripedRows responsiveLayout="scroll">
                    <Column field="turno_id" header="Turno">
                        <template #body="{ data }">
                            <span class="font-mono text-xs font-semibold text-slate-300 bg-slate-900 border border-slate-800 px-2 py-1 rounded-md">
                                #{{ data.turno_id }}
                            </span>
                        </template>
                    </Column>

                    <Column field="nombre_usuario" header="Cajero">
                        <template #body="{ data }">
                            <span class="text-sm font-medium text-slate-200">{{ data.nombre_usuario || 'Sistema' }}</span>
                        </template>
                    </Column>

                    <Column field="ventas_totales" header="Ventas">
                        <template #body="{ data }">
                            <span class="text-sm font-bold text-emerald-400">{{ formatCurrency(data.ventas_totales) }}</span>
                        </template>
                    </Column>

                    <Column field="monto_contado" header="Contado">
                        <template #body="{ data }">
                            <span class="text-sm text-slate-200">{{ formatCurrency(data.monto_contado) }}</span>
                        </template>
                    </Column>

                    <Column field="diferencia" header="Diferencia">
                        <template #body="{ data }">
                            <span :class="[
                                'text-xs font-semibold px-2.5 py-1 rounded-full border',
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

                    <Column field="fecha_cierre" header="Cierre">
                        <template #body="{ data }">
                            <span class="text-xs text-slate-400">{{ formatDate(data.fecha_cierre) }}</span>
                        </template>
                    </Column>
                </DataTable>
            </div>
        </div>
    </div>
</template>