<script setup>
import { ref, computed, onMounted } from 'vue'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import InputNumber from 'primevue/inputnumber'
import Toast from 'primevue/toast'
import DialogHandler from '@/Helpers/DialogHandler'
import ProductoService from '@/Services/ProductoService'
import AlmacenService from '@/Services/AlmacenService'
import MovimientoService from '@/Services/MovimientoService'
import { showConfirmDialog } from '@/Helpers/Dialogs'

const dialogHandler = new DialogHandler()

const productos = ref([])
const almacenes = ref([])
const stockList = ref([])
const loading = ref(false)
const dialogVisible = ref(false)
const saving = ref(false)

const filtroTexto = ref('')
const filtroAlmacen = ref('')
const filtroStock = ref('')

const form = ref({
    producto_id: null,
    codigo_barras: '',
    nombre: '',
    precio: null
})

const stockPorProducto = computed(() => {
    const mapa = {}
    for (const row of stockList.value) {
        if (!mapa[row.producto_id]) {
            mapa[row.producto_id] = []
        }
        mapa[row.producto_id].push({
            almacen_id: Number(row.almacen_id),
            almacen: row.almacen,
            stock: Number(row.stock_actual)
        })
    }
    return mapa
})

const almacenSeleccionadoNombre = computed(() => {
    if (!filtroAlmacen.value) return ''
    const alm = almacenes.value.find(a => Number(a.almacen_id) === Number(filtroAlmacen.value))
    return alm ? alm.nombre : ''
})

const hayFiltrosActivos = computed(() => {
    return Boolean(filtroTexto.value.trim() || filtroAlmacen.value || filtroStock.value)
})

const productosFiltrados = computed(() => {
    const q = filtroTexto.value.trim().toLowerCase()

    return productos.value
        .map(p => {
            const desglose = stockPorProducto.value[p.producto_id] || []
            let stockMostrado = Number(p.stock) || 0

            if (filtroAlmacen.value) {
                const match = desglose.find(d => d.almacen_id === Number(filtroAlmacen.value))
                stockMostrado = match ? match.stock : 0
            }

            return {
                ...p,
                stock_mostrado: stockMostrado,
                desglose_almacenes: desglose
            }
        })
        .filter(p => {
            if (q) {
                const matchNombre = p.nombre?.toLowerCase().includes(q)
                const matchCodigo = p.codigo_barras?.toLowerCase().includes(q)
                if (!matchNombre && !matchCodigo) return false
            }

            if (filtroStock.value === 'con_stock' && p.stock_mostrado <= 0) return false
            if (filtroStock.value === 'bajo' && (p.stock_mostrado <= 0 || p.stock_mostrado > 5)) return false
            if (filtroStock.value === 'sin_stock' && p.stock_mostrado > 0) return false

            return true
        })
})

const limpiarFiltros = () => {
    filtroTexto.value = ''
    filtroAlmacen.value = ''
    filtroStock.value = ''
}

const loadData = async () => {
    loading.value = true
    try {
        const [prodRes, almRes, stockRes] = await Promise.all([
            ProductoService.get(),
            AlmacenService.get(),
            MovimientoService.stock()
        ])
        productos.value = prodRes.data.dataset
        almacenes.value = almRes.data.dataset
        stockList.value = stockRes.data.dataset
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        loading.value = false
    }
}

const nuevoProducto = () => {
    form.value = {
        producto_id: null,
        codigo_barras: '',
        nombre: '',
        precio: null
    }
    dialogVisible.value = true
}

const editarProducto = (producto) => {
    form.value = {
        producto_id: producto.producto_id,
        codigo_barras: producto.codigo_barras || '',
        nombre: producto.nombre,
        precio: Number(producto.precio)
    }
    dialogVisible.value = true
}

const guardarProducto = async () => {
    if (!form.value.nombre?.trim() || form.value.precio === null) {
        dialogHandler.showError('Nombre y precio son obligatorios')
        return
    }

    saving.value = true
    try {
        const payload = {
            ...form.value,
            nombre: form.value.nombre.trim(),
            codigo_barras: form.value.codigo_barras?.trim() || null
        }
        await ProductoService.post_or_put(payload)
        dialogHandler.showSuccess('Producto guardado correctamente')
        dialogVisible.value = false
        loadData()
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        saving.value = false
    }
}

const eliminarProducto = async (producto) => {
    const confirm = await showConfirmDialog('Eliminar producto', '¿Estás seguro?')
    if (!confirm) return

    try {
        await ProductoService.delete({ producto_id: producto.producto_id })
        dialogHandler.showSuccess('Producto eliminado')
        loadData()
    } catch (e) {
        dialogHandler.handleError(e)
    }
}

const formatCurrency = (value) => {
    return Number(value).toLocaleString('es-MX', { style: 'currency', currency: 'MXN' })
}

onMounted(loadData)
</script>

<template>
    <div>
        <Toast />

        <div class="space-y-6">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <div>
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl font-bold text-white tracking-tight">
                            Productos
                        </h1>
                        <span
                            class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                            {{ productosFiltrados.length }} registrados
                        </span>
                    </div>
                    <p class="text-sm text-slate-400 mt-1">
                        Gestión de catálogo e inventario por almacén
                    </p>
                </div>

                <Button label="Nuevo producto" icon="pi pi-plus"
                    class="bg-emerald-600 hover:bg-emerald-500 border-none text-white shadow-lg shadow-emerald-950/50"
                    @click="nuevoProducto" />
            </div>

            <!-- Barra de filtros -->
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative flex-1 min-w-[220px] max-w-sm">
                    <i class="pi pi-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-500 text-xs" />
                    <input v-model="filtroTexto" type="text" placeholder="Buscar por nombre o código de barras..."
                        class="w-full bg-[#111827] border border-slate-800 text-slate-200 text-xs rounded-xl pl-8 pr-3 py-2.5 focus:outline-none focus:border-emerald-500 placeholder:text-slate-500" />
                </div>

                <select v-model="filtroAlmacen"
                    class="bg-[#111827] border border-slate-800 text-slate-200 text-xs rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                    <option value="">Todos los almacenes</option>
                    <option v-for="a in almacenes" :key="a.almacen_id" :value="a.almacen_id">
                        {{ a.nombre }}
                    </option>
                </select>

                <select v-model="filtroStock"
                    class="bg-[#111827] border border-slate-800 text-slate-200 text-xs rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                    <option value="">Cualquier stock</option>
                    <option value="con_stock">Con existencias</option>
                    <option value="bajo">Stock bajo (1 - 5)</option>
                    <option value="sin_stock">Sin stock (0)</option>
                </select>

                <button v-if="hayFiltrosActivos" type="button" @click="limpiarFiltros"
                    class="px-3 py-2.5 rounded-xl bg-slate-800/80 hover:bg-slate-700 text-slate-300 text-xs font-medium transition-colors flex items-center gap-1.5">
                    <i class="pi pi-filter-slash text-xs" />
                    Limpiar
                </button>
            </div>

            <div class="rounded-2xl border border-slate-800/80 bg-[#111827] shadow-lg shadow-black/20 overflow-hidden">
                <DataTable :value="productosFiltrados" :loading="loading" responsiveLayout="scroll" paginator :rows="10"
                    :rowsPerPageOptions="[5, 10, 20, 50]">
                    <template #empty>
                        <div class="py-12 text-center text-slate-500 text-sm">
                            <i class="pi pi-box text-2xl mb-2 block text-slate-600"></i>
                            No hay productos que coincidan con el filtro
                        </div>
                    </template>

                    <Column field="nombre" header="Producto">
                        <template #body="{ data }">
                            <div class="flex items-center gap-3">
                                <div
                                    class="h-9 w-9 rounded-xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400 font-bold text-sm shrink-0">
                                    {{ data.nombre.charAt(0).toUpperCase() }}
                                </div>
                                <span class="font-medium text-slate-200">
                                    {{ data.nombre }}
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column field="codigo_barras" header="Código de Barras">
                        <template #body="{ data }">
                            <span v-if="data.codigo_barras"
                                class="text-xs font-mono text-slate-300 bg-[#090D16] border border-slate-800 px-2.5 py-1 rounded-md">
                                {{ data.codigo_barras }}
                            </span>
                            <span v-else class="text-xs text-slate-500 italic">
                                Sin código
                            </span>
                        </template>
                    </Column>

                    <Column field="precio" header="Precio">
                        <template #body="{ data }">
                            <span class="text-sm font-bold text-emerald-400">
                                {{ formatCurrency(data.precio) }}
                            </span>
                        </template>
                    </Column>

                    <Column field="stock_mostrado"
                        :header="filtroAlmacen ? `Stock (${almacenSeleccionadoNombre})` : 'Stock Total'">
                        <template #body="{ data }">
                            <div class="flex flex-col gap-1.5 items-start">
                                <span :class="[
                                    'text-xs font-semibold px-2.5 py-1 rounded-full border',
                                    data.stock_mostrado > 5
                                        ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20'
                                        : 'bg-rose-500/10 text-rose-400 border-rose-500/20'
                                ]">
                                    {{ data.stock_mostrado }} uds.
                                </span>

                                <div v-if="!filtroAlmacen && data.desglose_almacenes.length > 0"
                                    class="flex flex-wrap gap-1">
                                    <span v-for="d in data.desglose_almacenes" :key="d.almacen_id"
                                        class="text-[10px] font-medium px-2 py-0.5 rounded-md bg-[#090D16] text-slate-400 border border-slate-800">
                                        {{ d.almacen }}: <strong class="text-slate-200">{{ d.stock }}</strong>
                                    </span>
                                </div>
                            </div>
                        </template>
                    </Column>

                    <Column header="Acciones" style="width: 120px">
                        <template #body="{ data }">
                            <div class="flex gap-1">
                                <Button icon="pi pi-pencil" rounded text severity="secondary"
                                    @click="editarProducto(data)" />
                                <Button icon="pi pi-trash" rounded text severity="danger"
                                    @click="eliminarProducto(data)" />
                            </div>
                        </template>
                    </Column>
                </DataTable>
            </div>
        </div>

        <Dialog v-model:visible="dialogVisible" modal :closable="false" :style="{ width: '90vw', maxWidth: '440px' }">
            <template #header>
                <div class="flex items-center gap-3">
                    <div
                        class="h-10 w-10 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 flex items-center justify-center">
                        <i class="pi pi-box text-lg" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-white">
                            {{ form.producto_id ? 'Editar producto' : 'Nuevo producto' }}
                        </h2>
                        <p class="text-xs text-slate-400">
                            Datos generales y precio
                        </p>
                    </div>
                </div>
            </template>

            <div class="space-y-4 pt-2">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        Nombre del producto
                    </label>
                    <InputText v-model="form.nombre" class="w-full" placeholder="Ej. Coca-Cola 600ml" />
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        Código de barras <span class="text-slate-500 normal-case font-normal">(opcional)</span>
                    </label>
                    <InputText v-model="form.codigo_barras" class="w-full font-mono" placeholder="7501055300075"
                        maxlength="100" />
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        Precio
                    </label>
                    <InputNumber v-model="form.precio" mode="currency" currency="MXN" locale="es-MX" :min="0"
                        class="w-full" inputClass="w-full" />
                </div>
            </div>

            <template #footer>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800 mt-2">
                    <Button label="Cancelar" text severity="secondary" @click="dialogVisible = false" />
                    <Button label="Guardar" icon="pi pi-check" :loading="saving"
                        class="bg-emerald-600 hover:bg-emerald-500 border-none text-white" @click="guardarProducto" />
                </div>
            </template>
        </Dialog>
    </div>
</template>