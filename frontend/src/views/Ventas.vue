<script setup>
import { ref, onMounted } from 'vue'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import Toast from 'primevue/toast'
import DialogHandler from '@/Helpers/DialogHandler'
import VentaService from '@/Services/VentaService'

const dialogHandler = new DialogHandler()

const ventas = ref([])
const loading = ref(false)
const dialogVisible = ref(false)
const ventaSeleccionada = ref(null)

const loadVentas = async () => {
    loading.value = true
    try {
        const response = await VentaService.get()
        ventas.value = response.data.dataset
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        loading.value = false
    }
}

const verDetalle = (venta) => {
    ventaSeleccionada.value = venta
    dialogVisible.value = true
}

const formatCurrency = (value) => {
    return Number(value).toLocaleString('es-MX', { style: 'currency', currency: 'MXN' })
}

const formatDate = (value) => {
    if (!value) return ''
    return new Date(value).toLocaleString('es-MX', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit'
    })
}

const imprimirRecibo = (venta) => {
    const win = window.open('', '_blank', 'width=380,height=600')
    const filas = (venta.detalles || []).map(d => `
        <tr>
            <td>${d.cantidad}x ${d.nombre_producto}</td>
            <td style="text-align:right">${formatCurrency(d.subtotal)}</td>
        </tr>
    `).join('')

    win.document.write(`
        <html>
        <head>
            <title>Ticket #${venta.venta_id}</title>
            <style>
                body { font-family: monospace; width: 280px; margin: 0 auto; padding: 12px; font-size: 12px; color: #000; }
                h2 { text-align: center; margin: 0 0 4px 0; font-size: 16px; }
                .center { text-align: center; }
                .line { border-top: 1px dashed #000; margin: 8px 0; }
                table { width: 100%; border-collapse: collapse; }
                td { padding: 3px 0; vertical-align: top; }
                .totales td { font-weight: bold; }
            </style>
        </head>
        <body>
            <h2>TICKET DE VENTA</h2>
            <div class="center">Folio: #${venta.venta_id}</div>
            <div class="center">${formatDate(venta.fecha)}</div>
            <div class="line"></div>
            <table>${filas}</table>
            <div class="line"></div>
            <table class="totales">
                <tr><td>TOTAL</td><td style="text-align:right">${formatCurrency(venta.total)}</td></tr>
                <tr><td>PAGO CON</td><td style="text-align:right">${formatCurrency(venta.pago_con)}</td></tr>
                <tr><td>CAMBIO</td><td style="text-align:right">${formatCurrency(venta.cambio)}</td></tr>
            </table>
            <div class="line"></div>
            <div class="center">Gracias por su compra</div>
        </body>
        </html>
    `)
    win.document.close()
    win.focus()
    win.print()
    win.close()
}

onMounted(loadVentas)
</script>

<template>
    <div>
        <Toast />

        <div class="space-y-6">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <div>
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl font-bold text-white tracking-tight">
                            Ventas
                        </h1>
                        <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                            {{ ventas.length }} registradas
                        </span>
                    </div>
                    <p class="text-sm text-slate-400 mt-1">
                        Historial de ventas y reimpresión de recibos
                    </p>
                </div>

                <Button label="Actualizar" icon="pi pi-refresh" :loading="loading"
                    class="bg-emerald-600 hover:bg-emerald-500 border-none text-white shadow-lg shadow-emerald-950/50"
                    @click="loadVentas" />
            </div>

            <div class="rounded-2xl border border-slate-800/80 bg-[#111827] shadow-lg shadow-black/20 overflow-hidden">
                <DataTable :value="ventas" :loading="loading" responsiveLayout="scroll" paginator :rows="10"
                    :rowsPerPageOptions="[5, 10, 20, 50]">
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
                            <span class="text-sm font-bold text-white tabular-nums">
                                {{ formatCurrency(data.total) }}
                            </span>
                        </template>
                    </Column>

                    <Column field="pago_con" header="Pago con">
                        <template #body="{ data }">
                            <span class="text-sm text-slate-400 tabular-nums">
                                {{ formatCurrency(data.pago_con) }}
                            </span>
                        </template>
                    </Column>

                    <Column field="cambio" header="Cambio">
                        <template #body="{ data }">
                            <span class="text-sm font-semibold text-emerald-400 tabular-nums">
                                {{ formatCurrency(data.cambio) }}
                            </span>
                        </template>
                    </Column>

                    <Column header="Acciones" style="width: 120px">
                        <template #body="{ data }">
                            <div class="flex gap-1">
                                <Button icon="pi pi-eye" rounded text severity="secondary" title="Ver detalle"
                                    @click="verDetalle(data)" />
                                <Button icon="pi pi-print" rounded text severity="success" title="Imprimir recibo"
                                    @click="imprimirRecibo(data)" />
                            </div>
                        </template>
                    </Column>
                </DataTable>
            </div>
        </div>

        <Dialog v-model:visible="dialogVisible" modal :closable="false" :style="{ width: '90vw', maxWidth: '500px' }">
            <template #header>
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 flex items-center justify-center">
                        <i class="pi pi-receipt text-lg" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-white">
                            Venta #{{ ventaSeleccionada?.venta_id }}
                        </h2>
                        <p class="text-xs text-slate-400">
                            {{ formatDate(ventaSeleccionada?.fecha) }}
                        </p>
                    </div>
                </div>
            </template>

            <div v-if="ventaSeleccionada" class="space-y-4 pt-2">
                <div class="rounded-xl border border-slate-800 overflow-hidden bg-[#090D16]">
                    <table class="w-full text-sm">
                        <thead class="bg-[#0F1624] text-slate-400 border-b border-slate-800 text-xs uppercase tracking-wider">
                            <tr>
                                <th class="text-left px-3.5 py-2.5 font-semibold">Producto</th>
                                <th class="text-center px-3 py-2.5 font-semibold">Cant.</th>
                                <th class="text-right px-3 py-2.5 font-semibold">P. Unit</th>
                                <th class="text-right px-3.5 py-2.5 font-semibold">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/80 tabular-nums">
                            <tr v-for="item in ventaSeleccionada.detalles" :key="item.detalle_id">
                                <td class="px-3.5 py-2.5 font-medium text-slate-200">{{ item.nombre_producto }}</td>
                                <td class="px-3 py-2.5 text-center text-slate-400">{{ item.cantidad }}</td>
                                <td class="px-3 py-2.5 text-right text-slate-400">{{ formatCurrency(item.precio_unitario) }}</td>
                                <td class="px-3.5 py-2.5 text-right font-semibold text-white">{{ formatCurrency(item.subtotal) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="bg-[#090D16] rounded-xl p-4 space-y-2 text-sm border border-slate-800 tabular-nums">
                    <div class="flex justify-between text-slate-400">
                        <span>Pago con</span>
                        <span class="text-slate-200">{{ formatCurrency(ventaSeleccionada.pago_con) }}</span>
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
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800 mt-2">
                    <Button label="Cerrar" text severity="secondary" @click="dialogVisible = false" />
                    <Button label="Imprimir recibo" icon="pi pi-print"
                        class="bg-emerald-600 hover:bg-emerald-500 border-none text-white"
                        @click="imprimirRecibo(ventaSeleccionada)" />
                </div>
            </template>
        </Dialog>
    </div>
</template>