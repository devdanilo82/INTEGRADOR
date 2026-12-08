<script setup>
import { ref, computed, onMounted } from 'vue'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import Toast from 'primevue/toast'
import DialogHandler from '@/Helpers/DialogHandler'
import VentaService from '@/Services/VentaService'
import { useUserStore } from '@/stores/UserStore'
import { abrirPdf, normalizarErrorBlob } from '@/Helpers/Archivos'

const dialogHandler = new DialogHandler()
const userStore = useUserStore()

const ventas = ref([])
const loading = ref(false)
const dialogVisible = ref(false)
const ventaSeleccionada = ref(null)
const imprimiendoId = ref(null)

const hoy = () => new Date().toLocaleDateString('en-CA')
const filtros = ref({ desde: '', hasta: '', estado: '' })

const cancelarDialog = ref(false)
const ventaACancelar = ref(null)
const motivoCancelacion = ref('')
const cancelando = ref(false)

const metodos = { EFECTIVO: 'Efectivo', TARJETA: 'Tarjeta', TRANSFERENCIA: 'Transferencia' }

const puedeCancelar = computed(() => (userStore.user.permisos || []).includes('CANCELACIONES'))

const resumen = computed(() => {
    const completadas = ventas.value.filter(v => v.estado !== 'CANCELADA')
    return {
        total: completadas.reduce((acc, v) => acc + Number(v.total), 0),
        completadas: completadas.length,
        canceladas: ventas.value.length - completadas.length
    }
})

const loadVentas = async () => {
    loading.value = true
    try {
        const params = Object.fromEntries(Object.entries(filtros.value).filter(([, v]) => v))
        const response = await VentaService.get(params)
        ventas.value = response.data.dataset
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        loading.value = false
    }
}

const filtrarHoy = () => {
    filtros.value.desde = hoy()
    filtros.value.hasta = hoy()
    loadVentas()
}

const limpiarFiltros = () => {
    filtros.value = { desde: '', hasta: '', estado: '' }
    loadVentas()
}

const verDetalle = (venta) => {
    ventaSeleccionada.value = venta
    dialogVisible.value = true
}

const imprimirTicket = async (venta) => {
    imprimiendoId.value = venta.venta_id
    try {
        const res = await VentaService.ticket(venta.venta_id)
        abrirPdf(res.data)
    } catch (e) {
        dialogHandler.handleError(await normalizarErrorBlob(e))
    } finally {
        imprimiendoId.value = null
    }
}

const pedirCancelacion = (venta) => {
    ventaACancelar.value = venta
    motivoCancelacion.value = ''
    cancelarDialog.value = true
}

const confirmarCancelacion = async () => {
    if ((motivoCancelacion.value?.trim().length || 0) < 3) {
        dialogHandler.showError('Escribe el motivo de la cancelación')
        return
    }

    cancelando.value = true
    try {
        await VentaService.cancelar({
            venta_id: ventaACancelar.value.venta_id,
            motivo: motivoCancelacion.value.trim()
        })
        dialogHandler.showSuccess(`Venta #${ventaACancelar.value.venta_id} cancelada; el stock fue devuelto`)
        cancelarDialog.value = false
        dialogVisible.value = false
        await loadVentas()
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        cancelando.value = false
    }
}

const formatCurrency = (value) => {
    return Number(value || 0).toLocaleString('es-MX', { style: 'currency', currency: 'MXN' })
}

const formatDate = (value) => {
    if (!value) return ''
    return new Date(String(value).replace(' ', 'T')).toLocaleString('es-MX', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit'
    })
}

onMounted(loadVentas)
</script>

<template>
    <div>
        <Toast />

        <div class="space-y-6">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <div>
                    <div class="flex items-center gap-3 flex-wrap">
                        <h1 class="text-2xl font-bold text-white tracking-tight">
                            Ventas
                        </h1>
                        <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                            {{ resumen.completadas }} completadas · {{ formatCurrency(resumen.total) }}
                        </span>
                        <span v-if="resumen.canceladas"
                            class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-rose-500/10 text-rose-400 border border-rose-500/20">
                            {{ resumen.canceladas }} canceladas
                        </span>
                    </div>
                    <p class="text-sm text-slate-400 mt-1">
                        Historial de ventas, cancelaciones y reimpresión de tickets
                    </p>
                </div>

                <Button label="Actualizar" icon="pi pi-refresh" :loading="loading"
                    class="bg-emerald-600 hover:bg-emerald-500 border-none text-white shadow-lg shadow-emerald-950/50"
                    @click="loadVentas" />
            </div>

            <!-- Filtros -->
            <div class="flex flex-wrap items-end gap-2">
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
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Estado</label>
                    <select v-model="filtros.estado"
                        class="bg-[#111827] border border-slate-800 text-slate-200 text-xs rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                        <option value="">Todas</option>
                        <option value="COMPLETADA">Completadas</option>
                        <option value="CANCELADA">Canceladas</option>
                    </select>
                </div>
                <Button label="Filtrar" icon="pi pi-filter" size="small" outlined severity="secondary" @click="loadVentas" />
                <Button label="Hoy" size="small" text severity="secondary" @click="filtrarHoy" />
                <Button label="Limpiar" size="small" text severity="secondary" @click="limpiarFiltros" />
            </div>

            <div class="rounded-2xl border border-slate-800/80 bg-[#111827] shadow-lg shadow-black/20 overflow-hidden">
                <DataTable :value="ventas" :loading="loading" responsiveLayout="scroll" paginator :rows="10"
                    :rowsPerPageOptions="[5, 10, 20, 50]" :rowClass="(v) => v.estado === 'CANCELADA' ? 'opacity-60' : ''">
                    <template #empty>
                        <div class="py-12 text-center text-slate-500 text-sm">
                            <i class="pi pi-receipt text-2xl mb-2 block text-slate-600"></i>
                            No hay ventas registradas
                        </div>
                    </template>

                    <Column field="venta_id" header="Folio" style="width: 110px">
                        <template #body="{ data }">
                            <span class="text-xs font-mono font-semibold text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 px-2.5 py-1 rounded-md">
                                #{{ data.venta_id }}
                            </span>
                        </template>
                    </Column>

                    <Column field="fecha" header="Fecha">
                        <template #body="{ data }">
                            <span class="text-sm text-slate-400 tabular-nums">
                                {{ formatDate(data.fecha) }}
                            </span>
                            <span v-if="data.cajero" class="block text-[11px] text-slate-500">{{ data.cajero }}</span>
                        </template>
                    </Column>

                    <Column header="Artículos">
                        <template #body="{ data }">
                            <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-[#090D16] text-slate-300 border border-slate-800">
                                {{ data.detalles?.reduce((acc, d) => acc + Number(d.cantidad), 0) || 0 }} uds.
                            </span>
                        </template>
                    </Column>

                    <Column field="total" header="Total">
                        <template #body="{ data }">
                            <span :class="['text-sm font-bold tabular-nums', data.estado === 'CANCELADA' ? 'text-slate-500 line-through' : 'text-white']">
                                {{ formatCurrency(data.total) }}
                            </span>
                            <span v-if="Number(data.descuento) > 0" class="block text-[11px] text-amber-400 tabular-nums">
                                Desc. -{{ formatCurrency(data.descuento) }}
                            </span>
                        </template>
                    </Column>

                    <Column header="Pago">
                        <template #body="{ data }">
                            <div class="flex flex-wrap gap-1">
                                <span v-for="p in data.pagos" :key="p.pago_id"
                                    class="text-[10px] font-semibold px-2 py-0.5 rounded-md bg-[#090D16] text-slate-300 border border-slate-800">
                                    {{ metodos[p.metodo] || p.metodo }}
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column field="estado" header="Estado">
                        <template #body="{ data }">
                            <span :class="[
                                'text-xs font-semibold px-2.5 py-1 rounded-full border',
                                data.estado === 'CANCELADA'
                                    ? 'bg-rose-500/10 text-rose-400 border-rose-500/20'
                                    : 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20'
                            ]">
                                {{ data.estado === 'CANCELADA' ? 'Cancelada' : 'Completada' }}
                            </span>
                        </template>
                    </Column>

                    <Column header="Acciones" style="width: 150px">
                        <template #body="{ data }">
                            <div class="flex gap-1">
                                <Button icon="pi pi-eye" rounded text severity="secondary" title="Ver detalle"
                                    @click="verDetalle(data)" />
                                <Button icon="pi pi-print" rounded text severity="success" title="Imprimir ticket"
                                    :loading="imprimiendoId === data.venta_id" @click="imprimirTicket(data)" />
                                <Button v-if="puedeCancelar && data.estado !== 'CANCELADA' && data.turno_estado === 'ABIERTO'"
                                    icon="pi pi-ban" rounded text severity="danger" title="Cancelar venta"
                                    @click="pedirCancelacion(data)" />
                            </div>
                        </template>
                    </Column>
                </DataTable>
            </div>
        </div>

        <Dialog v-model:visible="dialogVisible" modal :closable="false" :style="{ width: '90vw', maxWidth: '540px' }">
            <template #header>
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 flex items-center justify-center">
                        <i class="pi pi-receipt text-lg" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-white">
                            Venta #{{ ventaSeleccionada?.venta_id }}
                            <span v-if="ventaSeleccionada?.estado === 'CANCELADA'" class="ml-1 text-xs font-semibold text-rose-400">CANCELADA</span>
                        </h2>
                        <p class="text-xs text-slate-400">
                            {{ formatDate(ventaSeleccionada?.fecha) }}
                            <template v-if="ventaSeleccionada?.cajero"> · {{ ventaSeleccionada.cajero }}</template>
                        </p>
                    </div>
                </div>
            </template>

            <div v-if="ventaSeleccionada" class="space-y-4 pt-2">
                <div v-if="ventaSeleccionada.estado === 'CANCELADA'"
                    class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/20 text-xs text-rose-300 space-y-0.5">
                    <p><strong>Cancelada</strong> el {{ formatDate(ventaSeleccionada.fecha_cancelacion) }}
                        <template v-if="ventaSeleccionada.cancelado_por_nombre"> por {{ ventaSeleccionada.cancelado_por_nombre }}</template>
                    </p>
                    <p>Motivo: {{ ventaSeleccionada.motivo_cancelacion }}</p>
                </div>

                <div class="rounded-xl border border-slate-800 overflow-hidden bg-[#090D16]">
                    <table class="w-full text-sm">
                        <thead class="bg-[#0F1624] text-slate-400 border-b border-slate-800 text-xs uppercase tracking-wider">
                            <tr>
                                <th class="text-left px-3.5 py-2.5 font-semibold">Producto</th>
                                <th class="text-center px-3 py-2.5 font-semibold">Cant.</th>
                                <th class="text-right px-3 py-2.5 font-semibold">P. Unit</th>
                                <th class="text-right px-3 py-2.5 font-semibold">Desc.</th>
                                <th class="text-right px-3.5 py-2.5 font-semibold">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/80 tabular-nums">
                            <tr v-for="item in ventaSeleccionada.detalles" :key="item.detalle_id">
                                <td class="px-3.5 py-2.5 font-medium text-slate-200">{{ item.nombre_producto }}</td>
                                <td class="px-3 py-2.5 text-center text-slate-400">{{ item.cantidad }}</td>
                                <td class="px-3 py-2.5 text-right text-slate-400">{{ formatCurrency(item.precio_unitario) }}</td>
                                <td class="px-3 py-2.5 text-right text-amber-400">
                                    {{ Number(item.descuento) > 0 ? `-${formatCurrency(item.descuento)}` : '—' }}
                                </td>
                                <td class="px-3.5 py-2.5 text-right font-semibold text-white">{{ formatCurrency(item.subtotal) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="bg-[#090D16] rounded-xl p-4 space-y-2 text-sm border border-slate-800 tabular-nums">
                    <div class="flex justify-between text-slate-400">
                        <span>Subtotal</span>
                        <span class="text-slate-200">{{ formatCurrency(ventaSeleccionada.subtotal) }}</span>
                    </div>
                    <div v-if="Number(ventaSeleccionada.descuento) > 0" class="flex justify-between text-slate-400">
                        <span>Descuento</span>
                        <span class="text-amber-400">-{{ formatCurrency(ventaSeleccionada.descuento) }}</span>
                    </div>
                    <div class="flex justify-between text-slate-500 text-xs">
                        <span>IVA incluido</span>
                        <span>{{ formatCurrency(ventaSeleccionada.impuestos) }}</span>
                    </div>
                    <div v-for="p in ventaSeleccionada.pagos" :key="p.pago_id" class="flex justify-between text-slate-400">
                        <span>
                            {{ metodos[p.metodo] || p.metodo }}
                            <span v-if="p.referencia" class="text-[11px] text-slate-500">({{ p.referencia }})</span>
                        </span>
                        <span class="text-slate-200">{{ formatCurrency(p.monto) }}</span>
                    </div>
                    <div class="flex justify-between text-slate-400">
                        <span>Cambio</span>
                        <span class="font-semibold text-emerald-400">{{ formatCurrency(ventaSeleccionada.cambio) }}</span>
                    </div>
                    <div class="flex justify-between text-base font-bold text-white pt-2.5 border-t border-slate-800">
                        <span>Total</span>
                        <span class="text-emerald-400">{{ formatCurrency(ventaSeleccionada.total) }}</span>
                    </div>
                </div>
            </div>

            <template #footer>
                <div class="flex justify-between gap-2 pt-3 border-t border-slate-800 mt-2 w-full">
                    <Button v-if="puedeCancelar && ventaSeleccionada?.estado !== 'CANCELADA' && ventaSeleccionada?.turno_estado === 'ABIERTO'"
                        label="Cancelar venta" icon="pi pi-ban" text severity="danger"
                        @click="pedirCancelacion(ventaSeleccionada)" />
                    <span v-else></span>
                    <div class="flex gap-2">
                        <Button label="Cerrar" text severity="secondary" @click="dialogVisible = false" />
                        <Button label="Imprimir ticket" icon="pi pi-print" :loading="imprimiendoId === ventaSeleccionada?.venta_id"
                            class="bg-emerald-600 hover:bg-emerald-500 border-none text-white"
                            @click="imprimirTicket(ventaSeleccionada)" />
                    </div>
                </div>
            </template>
        </Dialog>

        <Dialog v-model:visible="cancelarDialog" modal :closable="false" :style="{ width: '90vw', maxWidth: '420px' }">
            <template #header>
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-xl bg-rose-500/10 border border-rose-500/20 text-rose-400 flex items-center justify-center">
                        <i class="pi pi-ban text-lg" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-white">Cancelar venta #{{ ventaACancelar?.venta_id }}</h2>
                        <p class="text-xs text-slate-400">Total {{ formatCurrency(ventaACancelar?.total) }}</p>
                    </div>
                </div>
            </template>

            <div class="space-y-3 pt-2">
                <p class="text-xs text-slate-400">
                    Los productos regresan al inventario y la venta deja de contar en el turno.
                    Devuelve al cliente el dinero cobrado. Esta acción no se puede deshacer.
                </p>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        Motivo
                    </label>
                    <InputText v-model="motivoCancelacion" class="w-full" maxlength="255"
                        placeholder="Ej. Cobro duplicado, el cliente devolvió el producto" autofocus />
                </div>
            </div>

            <template #footer>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800 mt-2">
                    <Button label="Volver" text severity="secondary" @click="cancelarDialog = false" />
                    <Button label="Cancelar venta" icon="pi pi-ban" severity="danger" :loading="cancelando"
                        @click="confirmarCancelacion" />
                </div>
            </template>
        </Dialog>
    </div>
</template>
