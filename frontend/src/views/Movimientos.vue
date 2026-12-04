<script setup>
import { ref, computed, onMounted } from 'vue'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import Toast from 'primevue/toast'
import DialogHandler from '@/Helpers/DialogHandler'
import MovimientoService from '@/Services/MovimientoService'
import ProductoService from '@/Services/ProductoService'
import AlmacenService from '@/Services/AlmacenService'

const dialogHandler = new DialogHandler()

const vistaActiva = ref('kardex') // 'kardex' | 'stock'
const movimientos = ref([])
const stockList = ref([])
const productos = ref([])
const almacenes = ref([])
const conceptos = ref([])

const filtroAlmacen = ref('')
const filtroTipo = ref('')
const filtroTexto = ref('')

const busquedaProducto = ref('')
const cantidadMasiva = ref(10)
const loading = ref(false)
const dialogVisible = ref(false)
const saving = ref(false)

const form = ref({
    almacen_origen_id: '',
    almacen_destino_id: '',
    concepto_id: '',
    observaciones: '',
    productos: []
})

const conceptoSeleccionado = computed(() => {
    return conceptos.value.find(c => c.concepto_id === Number(form.value.concepto_id)) || null
})

const esTraspaso = computed(() => {
    return Boolean(conceptoSeleccionado.value?.es_traspaso)
})

const requiereStockOrigen = computed(() => {
    if (!conceptoSeleccionado.value) return false
    return conceptoSeleccionado.value.tipo === 'SALIDA' || Boolean(conceptoSeleccionado.value.es_traspaso)
})

const stockOrigenMapa = computed(() => {
    const mapa = {}
    if (!form.value.almacen_origen_id) return mapa

    for (const row of stockList.value) {
        if (Number(row.almacen_id) === Number(form.value.almacen_origen_id)) {
            mapa[row.producto_id] = Number(row.stock_actual) || 0
        }
    }
    return mapa
})

const stockDisponibleEnOrigen = (producto_id) => {
    if (!form.value.almacen_origen_id) return null
    return stockOrigenMapa.value[producto_id] ?? 0
}

const hayFiltrosActivos = computed(() => {
    return Boolean(filtroAlmacen.value || filtroTipo.value || filtroTexto.value.trim())
})

const movimientosFiltrados = computed(() => {
    const q = filtroTexto.value.trim().toLowerCase()

    return movimientos.value.filter(m => {
        if (filtroAlmacen.value && Number(m.almacen_id) !== Number(filtroAlmacen.value)) {
            return false
        }
        if (filtroTipo.value && m.tipo !== filtroTipo.value) {
            return false
        }
        if (q) {
            const matchProducto = m.producto?.toLowerCase().includes(q)
            const matchConcepto = m.concepto?.toLowerCase().includes(q)
            const matchObs = m.observaciones?.toLowerCase().includes(q)
            const matchAlmacen = m.almacen?.toLowerCase().includes(q)
            const matchUsuario = m.usuario?.toLowerCase().includes(q)
            if (!matchProducto && !matchConcepto && !matchObs && !matchAlmacen && !matchUsuario) {
                return false
            }
        }
        return true
    })
})

const stockFiltrado = computed(() => {
    const q = filtroTexto.value.trim().toLowerCase()

    return stockList.value.filter(s => {
        if (filtroAlmacen.value && Number(s.almacen_id) !== Number(filtroAlmacen.value)) {
            return false
        }
        if (q) {
            const matchProducto = s.producto?.toLowerCase().includes(q)
            const matchCodigo = s.codigo_barras?.toLowerCase().includes(q)
            const matchAlmacen = s.almacen?.toLowerCase().includes(q)
            if (!matchProducto && !matchCodigo && !matchAlmacen) {
                return false
            }
        }
        return true
    })
})

const productosFiltrados = computed(() => {
    const q = busquedaProducto.value.trim().toLowerCase()
    if (!q) return productos.value

    return productos.value.filter(p =>
        p.nombre.toLowerCase().includes(q) ||
        (p.codigo_barras && p.codigo_barras.toLowerCase().includes(q))
    )
})

const totalUnidades = computed(() => {
    return form.value.productos.reduce((acc, p) => acc + (Number(p.cantidad) || 0), 0)
})

const limpiarFiltros = () => {
    filtroAlmacen.value = ''
    filtroTipo.value = ''
    filtroTexto.value = ''
}

const loadData = async () => {
    loading.value = true
    try {
        const [movRes, stockRes] = await Promise.all([
            MovimientoService.get(),
            MovimientoService.stock()
        ])
        movimientos.value = movRes.data.dataset
        stockList.value = stockRes.data.dataset
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        loading.value = false
    }
}

const loadCatalogos = async () => {
    try {
        const [prodRes, almRes, concRes] = await Promise.all([
            ProductoService.get(),
            AlmacenService.get(),
            MovimientoService.conceptos()
        ])
        productos.value = prodRes.data.dataset
        almacenes.value = almRes.data.dataset
        conceptos.value = concRes.data.dataset
    } catch (e) {
        dialogHandler.handleError(e)
    }
}

const nuevoMovimiento = () => {
    form.value = {
        almacen_origen_id: almacenes.value.length === 1 ? almacenes.value[0].almacen_id : '',
        almacen_destino_id: '',
        concepto_id: '',
        observaciones: '',
        productos: []
    }
    busquedaProducto.value = ''
    cantidadMasiva.value = 10
    dialogVisible.value = true
}

const agregarRapido = (prod) => {
    const disponible = stockDisponibleEnOrigen(prod.producto_id)
    const existente = form.value.productos.find(p => p.producto_id === prod.producto_id)
    const cantidadSiguiente = existente ? (Number(existente.cantidad) || 0) + 1 : 1

    if (requiereStockOrigen.value && disponible !== null && cantidadSiguiente > disponible) {
        dialogHandler.showError(`Stock insuficiente en almacén origen para ${prod.nombre} (disponible: ${disponible})`)
        return
    }

    if (existente) {
        existente.cantidad = cantidadSiguiente
    } else {
        form.value.productos.unshift({
            producto_id: prod.producto_id,
            nombre: prod.nombre,
            codigo_barras: prod.codigo_barras,
            cantidad: 1
        })
    }
}

const agregarTodos = () => {
    const existentes = new Set(form.value.productos.map(p => p.producto_id))
    let omitidosSinStock = 0

    const nuevos = productos.value
        .filter(p => !existentes.has(p.producto_id))
        .filter(p => {
            if (!requiereStockOrigen.value) return true
            const disp = stockDisponibleEnOrigen(p.producto_id) ?? 0
            if (disp < 1) {
                omitidosSinStock++
                return false
            }
            return true
        })
        .map(p => ({
            producto_id: p.producto_id,
            nombre: p.nombre,
            codigo_barras: p.codigo_barras,
            cantidad: 1
        }))

    form.value.productos.push(...nuevos)

    if (omitidosSinStock > 0) {
        dialogHandler.showError(`Se omitieron ${omitidosSinStock} producto(s) sin stock en el almacén origen`)
    }
}

const aplicarCantidadATodos = () => {
    const qty = Number(cantidadMasiva.value)
    if (!qty || qty < 1) {
        dialogHandler.showError('Ingresa una cantidad válida mayor a 0')
        return
    }

    if (requiereStockOrigen.value && form.value.almacen_origen_id) {
        const excede = form.value.productos.find(item => {
            const disp = stockDisponibleEnOrigen(item.producto_id) ?? 0
            return qty > disp
        })
        if (excede) {
            const disp = stockDisponibleEnOrigen(excede.producto_id) ?? 0
            dialogHandler.showError(`No puedes asignar ${qty} a "${excede.nombre}" (stock disponible: ${disp})`)
            return
        }
    }

    form.value.productos.forEach(item => {
        item.cantidad = qty
    })
}

const onEnterBusqueda = () => {
    const q = busquedaProducto.value.trim().toLowerCase()
    if (!q) return

    const exacto = productos.value.find(p => p.codigo_barras && p.codigo_barras.toLowerCase() === q)
    if (exacto) {
        agregarRapido(exacto)
        busquedaProducto.value = ''
        return
    }

    if (productosFiltrados.value.length === 1) {
        agregarRapido(productosFiltrados.value[0])
        busquedaProducto.value = ''
    }
}

const ajustarCantidad = (item, delta) => {
    const nueva = (Number(item.cantidad) || 0) + delta
    if (nueva < 1) return

    if (requiereStockOrigen.value && delta > 0 && form.value.almacen_origen_id) {
        const disp = stockDisponibleEnOrigen(item.producto_id) ?? 0
        if (nueva > disp) {
            dialogHandler.showError(`Stock máximo en origen para ${item.nombre}: ${disp}`)
            return
        }
    }

    item.cantidad = nueva
}

const quitarProducto = (index) => {
    form.value.productos.splice(index, 1)
}

const registrarMovimiento = async () => {
    if (!form.value.concepto_id || !form.value.almacen_origen_id) {
        dialogHandler.showError('Concepto y almacén son obligatorios')
        return
    }

    if (esTraspaso.value) {
        if (!form.value.almacen_destino_id) {
            dialogHandler.showError('Selecciona el almacén destino para el traspaso')
            return
        }
        if (Number(form.value.almacen_origen_id) === Number(form.value.almacen_destino_id)) {
            dialogHandler.showError('El almacén origen y destino no pueden ser el mismo')
            return
        }
    }

    if (form.value.productos.length === 0) {
        dialogHandler.showError('Agrega al menos un producto a la lista')
        return
    }

    const invalido = form.value.productos.some(p => !p.cantidad || Number(p.cantidad) < 1)
    if (invalido) {
        dialogHandler.showError('Todas las cantidades deben ser mayores a 0')
        return
    }

    if (requiereStockOrigen.value) {
        for (const item of form.value.productos) {
            const disp = stockDisponibleEnOrigen(item.producto_id) ?? 0
            if (Number(item.cantidad) > disp) {
                dialogHandler.showError(`Stock insuficiente en origen para ${item.nombre} (disponible: ${disp})`)
                return
            }
        }
    }

    saving.value = true
    try {
        const payload = {
            almacen_origen_id: Number(form.value.almacen_origen_id),
            almacen_destino_id: esTraspaso.value ? Number(form.value.almacen_destino_id) : null,
            concepto_id: Number(form.value.concepto_id),
            venta_id: null,
            observaciones: form.value.observaciones?.trim() || null,
            productos: form.value.productos.map(p => ({
                producto_id: Number(p.producto_id),
                cantidad: Number(p.cantidad)
            }))
        }

        await MovimientoService.registrar(payload)
        dialogHandler.showSuccess('Movimientos registrados correctamente')
        dialogVisible.value = false
        loadData()
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        saving.value = false
    }
}

const formatDate = (value) => {
    if (!value) return '-'
    return new Date(value.replace(' ', 'T')).toLocaleString('es-MX', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    })
}

onMounted(async () => {
    await Promise.all([loadCatalogos(), loadData()])
})
</script>

<template>
    <div>
        <Toast />

        <div class="space-y-6">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <div>
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl font-bold text-white tracking-tight">
                            Movimientos de Inventario
                        </h1>
                        <span
                            class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                            {{ vistaActiva === 'kardex' ? movimientosFiltrados.length : stockFiltrado.length }} registros
                        </span>
                    </div>
                    <p class="text-sm text-slate-400 mt-1">
                        Kardex de entradas, salidas, traspasos y existencias por almacén
                    </p>
                </div>

                <Button label="Nuevo movimiento" icon="pi pi-plus"
                    class="bg-emerald-600 hover:bg-emerald-500 border-none text-white shadow-lg shadow-emerald-950/50"
                    @click="nuevoMovimiento" />
            </div>

            <!-- Selector de vista y Filtros -->
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="inline-flex p-1 rounded-xl bg-[#111827] border border-slate-800/80">
                    <button type="button" @click="vistaActiva = 'kardex'" :class="[
                        'px-4 py-2 rounded-lg text-xs font-semibold transition-all flex items-center gap-2',
                        vistaActiva === 'kardex'
                            ? 'bg-emerald-600 text-white shadow'
                            : 'text-slate-400 hover:text-slate-200'
                    ]">
                        <i class="pi pi-history text-xs" />
                        Historial (Kardex)
                    </button>
                    <button type="button" @click="vistaActiva = 'stock'" :class="[
                        'px-4 py-2 rounded-lg text-xs font-semibold transition-all flex items-center gap-2',
                        vistaActiva === 'stock'
                            ? 'bg-emerald-600 text-white shadow'
                            : 'text-slate-400 hover:text-slate-200'
                    ]">
                        <i class="pi pi-warehouse text-xs" />
                        Stock por Almacén
                    </button>
                </div>

                <!-- Barra de filtros rápidos -->
                <div class="flex flex-wrap items-center gap-2">
                    <div class="relative">
                        <i class="pi pi-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-500 text-xs" />
                        <input v-model="filtroTexto" type="text"
                            :placeholder="vistaActiva === 'kardex' ? 'Buscar producto, concepto, nota...' : 'Buscar producto o código...'"
                            class="bg-[#111827] border border-slate-800 text-slate-200 text-xs rounded-xl pl-8 pr-3 py-2.5 w-56 focus:outline-none focus:border-emerald-500 placeholder:text-slate-500" />
                    </div>

                    <select v-model="filtroAlmacen"
                        class="bg-[#111827] border border-slate-800 text-slate-200 text-xs rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                        <option value="">Todos los almacenes</option>
                        <option v-for="a in almacenes" :key="a.almacen_id" :value="a.almacen_id">
                            {{ a.nombre }}
                        </option>
                    </select>

                    <select v-if="vistaActiva === 'kardex'" v-model="filtroTipo"
                        class="bg-[#111827] border border-slate-800 text-slate-200 text-xs rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                        <option value="">Todos los tipos</option>
                        <option value="ENTRADA">Solo Entradas</option>
                        <option value="SALIDA">Solo Salidas</option>
                    </select>

                    <button v-if="hayFiltrosActivos" type="button" @click="limpiarFiltros"
                        class="px-3 py-2.5 rounded-xl bg-slate-800/80 hover:bg-slate-700 text-slate-300 text-xs font-medium transition-colors flex items-center gap-1.5">
                        <i class="pi pi-filter-slash text-xs" />
                        Limpiar
                    </button>
                </div>
            </div>

            <!-- Tabla Kardex -->
            <div v-if="vistaActiva === 'kardex'"
                class="rounded-2xl border border-slate-800/80 bg-[#111827] shadow-lg shadow-black/20 overflow-hidden">
                <DataTable :value="movimientosFiltrados" :loading="loading" responsiveLayout="scroll" paginator :rows="10"
                    :rowsPerPageOptions="[5, 10, 20, 50]">
                    <template #empty>
                        <div class="py-12 text-center text-slate-500 text-sm">
                            <i class="pi pi-arrows-h text-2xl mb-2 block text-slate-600"></i>
                            No hay movimientos que coincidan con el filtro
                        </div>
                    </template>

                    <Column field="fecha" header="Fecha">
                        <template #body="{ data }">
                            <span class="text-xs text-slate-400 whitespace-nowrap">
                                {{ formatDate(data.fecha) }}
                            </span>
                        </template>
                    </Column>

                    <Column field="producto" header="Producto">
                        <template #body="{ data }">
                            <span class="font-medium text-slate-200">
                                {{ data.producto }}
                            </span>
                        </template>
                    </Column>

                    <Column field="almacen" header="Almacén">
                        <template #body="{ data }">
                            <span
                                class="inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-lg bg-slate-800/80 text-slate-200 border border-slate-700/70">
                                <i class="pi pi-warehouse text-[10px] text-slate-400" />
                                {{ data.almacen }}
                            </span>
                        </template>
                    </Column>

                    <Column field="concepto" header="Concepto">
                        <template #body="{ data }">
                            <div class="flex items-center gap-2">
                                <span :class="[
                                    'text-xs font-semibold px-2.5 py-1 rounded-full border',
                                    data.tipo === 'ENTRADA'
                                        ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20'
                                        : 'bg-rose-500/10 text-rose-400 border-rose-500/20'
                                ]">
                                    {{ data.tipo }}
                                </span>
                                <span class="text-xs text-slate-300">
                                    {{ data.concepto }}
                                </span>
                            </div>
                        </template>
                    </Column>

                    <Column field="cantidad" header="Cantidad">
                        <template #body="{ data }">
                            <span :class="[
                                'text-sm font-bold',
                                data.tipo === 'ENTRADA' ? 'text-emerald-400' : 'text-rose-400'
                            ]">
                                {{ data.tipo === 'ENTRADA' ? '+' : '-' }}{{ data.cantidad }}
                            </span>
                        </template>
                    </Column>

                    <Column field="usuario" header="Usuario">
                        <template #body="{ data }">
                            <span class="text-xs text-slate-400">
                                {{ data.usuario }}
                            </span>
                        </template>
                    </Column>

                    <Column field="observaciones" header="Observaciones">
                        <template #body="{ data }">
                            <span v-if="data.observaciones" class="text-xs text-slate-300">
                                {{ data.observaciones }}
                            </span>
                            <span v-else class="text-xs text-slate-500 italic">
                                Sin notas
                            </span>
                        </template>
                    </Column>
                </DataTable>
            </div>

            <!-- Tabla Stock por Almacén -->
            <div v-else
                class="rounded-2xl border border-slate-800/80 bg-[#111827] shadow-lg shadow-black/20 overflow-hidden">
                <DataTable :value="stockFiltrado" :loading="loading" responsiveLayout="scroll" paginator :rows="10"
                    :rowsPerPageOptions="[5, 10, 20, 50]">
                    <template #empty>
                        <div class="py-12 text-center text-slate-500 text-sm">
                            <i class="pi pi-box text-2xl mb-2 block text-slate-600"></i>
                            No hay existencias que coincidan con el filtro
                        </div>
                    </template>

                    <Column field="almacen" header="Almacén">
                        <template #body="{ data }">
                            <span
                                class="inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-lg bg-slate-800/80 text-slate-200 border border-slate-700/70">
                                <i class="pi pi-warehouse text-[10px] text-slate-400" />
                                {{ data.almacen }}
                            </span>
                        </template>
                    </Column>

                    <Column field="producto" header="Producto">
                        <template #body="{ data }">
                            <span class="text-sm font-medium text-slate-200">
                                {{ data.producto }}
                            </span>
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

                    <Column field="stock_actual" header="Stock Actual">
                        <template #body="{ data }">
                            <span :class="[
                                'text-xs font-semibold px-2.5 py-1 rounded-full border',
                                Number(data.stock_actual) > 5
                                    ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20'
                                    : 'bg-rose-500/10 text-rose-400 border-rose-500/20'
                            ]">
                                {{ data.stock_actual }} uds.
                            </span>
                        </template>
                    </Column>
                </DataTable>
            </div>
        </div>

        <!-- Modal Registrar Movimiento Rápido (Pantalla Ancha) -->
        <Dialog v-model:visible="dialogVisible" modal :closable="false" :style="{ width: '96vw', maxWidth: '1100px' }">
            <template #header>
                <div class="flex items-center gap-3">
                    <div
                        class="h-10 w-10 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 flex items-center justify-center">
                        <i class="pi pi-arrows-h text-lg" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-white">
                            Registrar movimiento
                        </h2>
                        <p class="text-xs text-slate-400">
                            Escanea, haz clic en los productos o carga el catálogo completo en una sola tanda
                        </p>
                    </div>
                </div>
            </template>

            <div class="space-y-4 pt-2">
                <!-- Fila superior: Concepto, Almacenes y Observaciones -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                            Concepto
                        </label>
                        <select v-model="form.concepto_id"
                            class="w-full bg-[#090D16] border border-slate-800 text-slate-200 text-sm rounded-lg px-3 py-2 focus:outline-none focus:border-emerald-500">
                            <option value="" disabled>Selecciona un concepto</option>
                            <option v-for="c in conceptos" :key="c.concepto_id" :value="c.concepto_id">
                                [{{ c.tipo }}] {{ c.nombre }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                            {{ esTraspaso ? 'Almacén origen' : 'Almacén' }}
                        </label>
                        <select v-model="form.almacen_origen_id"
                            class="w-full bg-[#090D16] border border-slate-800 text-slate-200 text-sm rounded-lg px-3 py-2 focus:outline-none focus:border-emerald-500">
                            <option value="" disabled>Selecciona almacén</option>
                            <option v-for="a in almacenes" :key="a.almacen_id" :value="a.almacen_id">
                                {{ a.nombre }}
                            </option>
                        </select>
                    </div>

                    <div v-if="esTraspaso">
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                            Almacén destino
                        </label>
                        <select v-model="form.almacen_destino_id"
                            class="w-full bg-[#090D16] border border-slate-800 text-slate-200 text-sm rounded-lg px-3 py-2 focus:outline-none focus:border-emerald-500">
                            <option value="" disabled>Selecciona destino</option>
                            <option v-for="a in almacenes" :key="a.almacen_id" :value="a.almacen_id">
                                {{ a.nombre }}
                            </option>
                        </select>
                    </div>

                    <div :class="esTraspaso ? '' : 'md:col-span-2'">
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                            Observaciones <span class="text-slate-500 normal-case font-normal">(opcional)</span>
                        </label>
                        <InputText v-model="form.observaciones" class="w-full"
                            placeholder="Ej. Factura #402 o resurtido" maxlength="255" />
                    </div>
                </div>

                <!-- Área principal a 2 columnas -->
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 pt-3 border-t border-slate-800">
                    <!-- Columna izquierda: Buscador y catálogo amplio -->
                    <div class="lg:col-span-7 flex flex-col gap-3">
                        <div class="flex gap-2">
                            <div class="relative flex-1">
                                <i class="pi pi-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-500 text-sm" />
                                <input v-model="busquedaProducto" type="text" @keydown.enter.prevent="onEnterBusqueda"
                                    placeholder="Buscar por nombre o escanear código de barras (Enter)..."
                                    class="w-full bg-[#090D16] border border-slate-800 text-slate-100 text-sm rounded-lg pl-9 pr-3 py-2.5 focus:outline-none focus:border-emerald-500 placeholder:text-slate-500" />
                            </div>
                            <Button label="Agregar todos" icon="pi pi-list-check"
                                class="bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-100 text-xs shrink-0"
                                @click="agregarTodos" />
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 h-[380px] overflow-y-auto content-start pr-1">
                            <button v-for="p in productosFiltrados" :key="p.producto_id" type="button"
                                @click="agregarRapido(p)"
                                class="flex items-center justify-between gap-2 px-3.5 py-3 rounded-xl bg-[#090D16] hover:bg-emerald-500/10 border border-slate-800 hover:border-emerald-500/40 text-left transition-colors group">
                                <div class="min-w-0">
                                    <span class="block text-sm font-medium text-slate-200 truncate group-hover:text-emerald-300">
                                        {{ p.nombre }}
                                    </span>
                                    <div class="flex items-center gap-2 mt-0.5">
                                        <span v-if="p.codigo_barras" class="text-xs font-mono text-slate-500">
                                            {{ p.codigo_barras }}
                                        </span>
                                        <span v-if="form.almacen_origen_id"
                                            :class="[
                                                'text-[10px] font-semibold px-1.5 py-0.5 rounded',
                                                (stockDisponibleEnOrigen(p.producto_id) ?? 0) > 0
                                                    ? 'bg-emerald-500/10 text-emerald-400'
                                                    : 'bg-rose-500/10 text-rose-400'
                                            ]">
                                            Disp: {{ stockDisponibleEnOrigen(p.producto_id) ?? 0 }}
                                        </span>
                                    </div>
                                </div>
                                <div
                                    class="h-7 w-7 rounded-lg bg-slate-800/80 group-hover:bg-emerald-500/20 flex items-center justify-center shrink-0">
                                    <i class="pi pi-plus text-xs text-slate-400 group-hover:text-emerald-400" />
                                </div>
                            </button>

                            <div v-if="productosFiltrados.length === 0"
                                class="col-span-full py-12 text-center text-xs text-slate-500">
                                No se encontraron productos con esa búsqueda
                            </div>
                        </div>
                    </div>

                    <!-- Columna derecha: Tanda seleccionada -->
                    <div class="lg:col-span-5 flex flex-col bg-[#090D16] rounded-xl border border-slate-800 overflow-hidden h-[432px]">
                        <div class="flex items-center justify-between px-4 py-3 border-b border-slate-800 bg-[#0d1320]">
                            <span class="text-xs font-semibold uppercase tracking-wider text-slate-300">
                                En lista ({{ form.productos.length }} · {{ totalUnidades }} uds.)
                            </span>
                            <button v-if="form.productos.length > 0" type="button" @click="form.productos = []"
                                class="text-xs text-rose-400 hover:text-rose-300 font-medium">
                                Limpiar todo
                            </button>
                        </div>

                        <!-- Barra para rellenar todos con X cantidad -->
                        <div v-if="form.productos.length > 0"
                            class="flex items-center justify-between gap-2 px-3.5 py-2 border-b border-slate-800/80 bg-[#0b101b]">
                            <span class="text-xs text-slate-400">Rellenar todos con:</span>
                            <div class="flex items-center gap-1.5">
                                <input v-model.number="cantidadMasiva" type="number" min="1"
                                    @keydown.enter.prevent="aplicarCantidadATodos"
                                    class="w-16 h-7 bg-[#111827] border border-slate-700 rounded-md text-center text-xs font-semibold text-white focus:outline-none focus:border-emerald-500" />
                                <button type="button" @click="aplicarCantidadATodos"
                                    class="px-2.5 h-7 rounded-md bg-emerald-600/20 hover:bg-emerald-600/30 border border-emerald-500/30 text-emerald-400 text-xs font-semibold transition-colors">
                                    Aplicar
                                </button>
                            </div>
                        </div>

                        <div v-if="form.productos.length > 0" class="flex-1 overflow-y-auto divide-y divide-slate-800/80">
                            <div v-for="(item, index) in form.productos" :key="item.producto_id"
                                class="flex items-center justify-between gap-2 px-3.5 py-2.5">
                                <div class="min-w-0">
                                    <span class="block text-sm text-slate-200 font-medium truncate">
                                        {{ item.nombre }}
                                    </span>
                                    <span v-if="p?.codigo_barras || item.codigo_barras"
                                        class="block text-[10px] font-mono text-slate-500">
                                        {{ item.codigo_barras }}
                                    </span>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <button type="button" @click="ajustarCantidad(item, -1)"
                                        class="h-7 w-7 rounded-md bg-slate-800 hover:bg-slate-700 text-slate-200 flex items-center justify-center text-xs">
                                        <i class="pi pi-minus text-[10px]" />
                                    </button>
                                    <input v-model.number="item.cantidad" type="number" min="1"
                                        class="w-14 h-7 bg-[#111827] border border-slate-700 rounded-md text-center text-xs font-semibold text-white focus:outline-none focus:border-emerald-500" />
                                    <button type="button" @click="ajustarCantidad(item, 1)"
                                        class="h-7 w-7 rounded-md bg-slate-800 hover:bg-slate-700 text-slate-200 flex items-center justify-center text-xs">
                                        <i class="pi pi-plus text-[10px]" />
                                    </button>
                                    <Button icon="pi pi-trash" rounded text severity="danger" size="small"
                                        @click="quitarProducto(index)" />
                                </div>
                            </div>
                        </div>

                        <div v-else class="flex-1 flex flex-col items-center justify-center p-6 text-center text-slate-500">
                            <i class="pi pi-shopping-cart text-2xl mb-2 text-slate-700" />
                            <p class="text-xs">
                                Haz clic en los productos de la izquierda, escanea un código o usa "Agregar todos"
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <template #footer>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800 mt-2">
                    <Button label="Cancelar" text severity="secondary" @click="dialogVisible = false" />
                    <Button :label="`Registrar (${totalUnidades} uds.)`" icon="pi pi-check" :loading="saving"
                        class="bg-emerald-600 hover:bg-emerald-500 border-none text-white"
                        @click="registrarMovimiento" />
                </div>
            </template>
        </Dialog>
    </div>
</template>