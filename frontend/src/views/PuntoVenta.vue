<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import Button from 'primevue/button'
import InputNumber from 'primevue/inputnumber'
import Dialog from 'primevue/dialog'
import Toast from 'primevue/toast'
import DialogHandler from '@/Helpers/DialogHandler'
import ProductoService from '@/Services/ProductoService'
import AlmacenService from '@/Services/AlmacenService'
import MovimientoService from '@/Services/MovimientoService'
import VentaService from '@/Services/VentaService'
import TurnoCajaService from '@/Services/TurnoCajaService'
import { getFotoProductoUrl } from '@/Helpers/fotoProducto'

const dialogHandler = new DialogHandler()

const productos = ref([])
const almacenVenta = ref(null)
const turnoActual = ref(null)
const sinAlmacenVenta = ref(false)
const loading = ref(false)
const saving = ref(false)
const busqueda = ref('')
const filtroStock = ref('todos')
const carrito = ref([])
const pagoCon = ref(null)
const searchInputRef = ref(null)
const fotosFallidas = ref(new Set())

const ticketDialog = ref(false)
const ultimaVenta = ref(null)

const denominaciones = [50, 100, 200, 500]

const urlFoto = (item) => {
    if (!item?.foto || fotosFallidas.value.has(item.producto_id)) return null
    return getFotoProductoUrl(item.foto) || null
}

const marcarFotoFallida = (producto_id) => {
    const nuevo = new Set(fotosFallidas.value)
    nuevo.add(producto_id)
    fotosFallidas.value = nuevo
}

const inicial = (nombre) => (nombre?.trim().charAt(0) || 'P').toUpperCase()

const loadCatalogoPOS = async () => {
    loading.value = true
    try {
        const [prodRes, almRes, turnoRes] = await Promise.all([
            ProductoService.get(),
            AlmacenService.get(),
            TurnoCajaService.actual()
        ])

        const almacenes = almRes.data.dataset || []
        const asignado = almacenes.find(a => Boolean(a.es_venta)) || null
        almacenVenta.value = asignado
        sinAlmacenVenta.value = !asignado
        turnoActual.value = turnoRes.data.dataset || null

        let stockMapa = {}
        if (asignado) {
            const stockRes = await MovimientoService.stock({ almacen_id: asignado.almacen_id })
            for (const row of (stockRes.data.dataset || [])) {
                stockMapa[row.producto_id] = Number(row.stock_actual) || 0
            }
        }

        fotosFallidas.value = new Set()
        productos.value = (prodRes.data.dataset || []).map(p => ({
            ...p,
            precio: Number(p.precio) || 0,
            stock: asignado ? (stockMapa[p.producto_id] ?? 0) : 0
        }))
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        loading.value = false
    }
}

const productosFiltrados = computed(() => {
    const q = busqueda.value.trim().toLowerCase()
    return productos.value.filter(p => {
        if (filtroStock.value === 'disponibles' && p.stock <= 0) return false
        if (filtroStock.value === 'bajo' && (p.stock <= 0 || p.stock > 5)) return false
        if (!q) return true
        return p.nombre.toLowerCase().includes(q) ||
            (p.codigo_barras && p.codigo_barras.toLowerCase().includes(q))
    })
})

const total = computed(() => {
    return carrito.value.reduce((acc, item) => acc + (item.precio * item.cantidad), 0)
})

const totalArticulos = computed(() => {
    return carrito.value.reduce((acc, item) => acc + item.cantidad, 0)
})

const diferenciaPago = computed(() => {
    if (pagoCon.value === null) return -total.value
    return pagoCon.value - total.value
})

const puedeCobrar = computed(() => {
    return Boolean(almacenVenta.value) && Boolean(turnoActual.value) && carrito.value.length > 0 && pagoCon.value !== null && pagoCon.value >= total.value
})

const cantidadEnCarrito = (producto_id) => {
    const item = carrito.value.find(i => i.producto_id === producto_id)
    return item ? item.cantidad : 0
}

const agregarAlCarrito = (producto) => {
    if (!turnoActual.value) {
        dialogHandler.showError('Abre un turno de caja antes de agregar productos a la venta')
        return
    }

    if (!almacenVenta.value) {
        dialogHandler.showError('Configura un almacén de ventas en el módulo de Almacenes')
        return
    }

    if (producto.stock <= 0) {
        dialogHandler.showError(`Sin stock en ${almacenVenta.value.nombre} para ${producto.nombre}`)
        return
    }

    const existente = carrito.value.find(i => i.producto_id === producto.producto_id)
    if (existente) {
        if (existente.cantidad >= producto.stock) {
            dialogHandler.showError(`Stock máximo alcanzado en ${almacenVenta.value.nombre} (${producto.stock})`)
            return
        }
        existente.cantidad++
    } else {
        carrito.value.push({
            producto_id: producto.producto_id,
            nombre: producto.nombre,
            foto: producto.foto || null,
            precio: Number(producto.precio),
            stock: Number(producto.stock),
            cantidad: 1
        })
    }
}

const buscarPorBarcode = () => {
    const codigo = busqueda.value.trim()
    if (!codigo) return

    const exacto = productos.value.find(p => p.codigo_barras === codigo)
    if (exacto) {
        agregarAlCarrito(exacto)
        busqueda.value = ''
    } else if (productosFiltrados.value.length === 1) {
        agregarAlCarrito(productosFiltrados.value[0])
        busqueda.value = ''
    }
}

const cambiarCantidad = (item, delta) => {
    const nueva = item.cantidad + delta
    if (nueva <= 0) {
        quitarDelCarrito(item.producto_id)
        return
    }
    if (nueva > item.stock) {
        dialogHandler.showError(`Stock máximo alcanzado (${item.stock})`)
        return
    }
    item.cantidad = nueva
}

const quitarDelCarrito = (producto_id) => {
    carrito.value = carrito.value.filter(i => i.producto_id !== producto_id)
}

const limpiarCarrito = () => {
    carrito.value = []
    pagoCon.value = null
}

const cobrar = async () => {
    if (!puedeCobrar.value || saving.value) return

    saving.value = true
    try {
        const payload = {
            pago_con: pagoCon.value,
            items: carrito.value.map(i => ({
                producto_id: i.producto_id,
                cantidad: i.cantidad
            }))
        }
        const response = await VentaService.post(payload)
        ultimaVenta.value = response.data.dataset
        ticketDialog.value = true
        limpiarCarrito()
        await loadCatalogoPOS()
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        saving.value = false
    }
}

const cerrarTicket = () => {
    ticketDialog.value = false
    searchInputRef.value?.focus()
}

const handleKeydown = (e) => {
    if (e.key === 'F2') {
        e.preventDefault()
        searchInputRef.value?.focus()
    } else if (e.key === 'F9' && puedeCobrar.value) {
        e.preventDefault()
        cobrar()
    }
}

const formatCurrency = (value) => {
    return Number(value || 0).toLocaleString('es-MX', { style: 'currency', currency: 'MXN' })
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

onMounted(() => {
    loadCatalogoPOS()
    window.addEventListener('keydown', handleKeydown)
})

onUnmounted(() => {
    window.removeEventListener('keydown', handleKeydown)
})
</script>

<template>
    <div>
        <Toast />

        <div v-if="!turnoActual && !loading"
            class="mb-5 p-4 rounded-2xl bg-amber-500/10 border border-amber-500/30 text-amber-300 flex items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <i class="pi pi-exclamation-triangle text-lg text-amber-400"></i>
                <div class="text-xs sm:text-sm">
                    <span class="font-bold">Turno cerrado:</span>
                    Abre un turno en la vista de <em>Turno y Corte de Caja</em> antes de cobrar ventas.
                </div>
            </div>
        </div>

        <div v-if="sinAlmacenVenta && !loading"
            class="mb-5 p-4 rounded-2xl bg-amber-500/10 border border-amber-500/30 text-amber-300 flex items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <i class="pi pi-exclamation-triangle text-lg text-amber-400"></i>
                <div class="text-xs sm:text-sm">
                    <span class="font-bold">Sin almacén de ventas asignado:</span>
                    Marca un almacén como <em>Almacén de ventas (POS)</em> en el módulo de Almacenes para operar la caja.
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <div class="lg:col-span-8 space-y-5">
                <div class="space-y-3">
                    <div class="relative group">
                        <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                            <i class="pi pi-barcode text-lg text-slate-500 group-focus-within:text-emerald-400 transition-colors"></i>
                        </div>
                        <input
                            ref="searchInputRef"
                            v-model="busqueda"
                            type="text"
                            placeholder="Escanear código de barras o buscar producto..."
                            class="w-full h-14 pl-12 pr-24 rounded-2xl bg-[#111827] border border-slate-800 text-slate-100 placeholder:text-slate-500 text-sm font-medium shadow-lg shadow-black/20 focus:outline-none focus:border-emerald-500/70 focus:ring-4 focus:ring-emerald-500/10 transition-all"
                            @keyup.enter="buscarPorBarcode"
                        />
                        <div class="absolute inset-y-0 right-3 flex items-center gap-2">
                            <button
                                v-if="busqueda"
                                @click="busqueda = ''"
                                class="h-7 w-7 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-slate-200 flex items-center justify-center transition-colors cursor-pointer"
                            >
                                <i class="pi pi-times text-xs"></i>
                            </button>
                            <kbd class="hidden sm:inline-flex items-center px-2 py-1 text-[11px] font-mono font-semibold text-slate-400 bg-[#090D16] border border-slate-800 rounded-lg">
                                F2
                            </kbd>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-1 bg-[#0F1624] border border-slate-800/80 p-1 rounded-xl">
                            <button
                                v-for="tab in [
                                    { id: 'todos', label: 'Todos' },
                                    { id: 'disponibles', label: 'Con stock' },
                                    { id: 'bajo', label: 'Stock bajo' }
                                ]"
                                :key="tab.id"
                                @click="filtroStock = tab.id"
                                :class="[
                                    'px-3.5 py-1.5 rounded-lg text-xs font-semibold transition-all cursor-pointer',
                                    filtroStock === tab.id
                                        ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/20 shadow-sm'
                                        : 'text-slate-400 hover:text-slate-200 border border-transparent'
                                ]"
                            >
                                {{ tab.label }}
                            </button>
                        </div>

                        <div class="flex items-center gap-2 flex-wrap">
                            <span v-if="turnoActual"
                                class="inline-flex items-center gap-1.5 text-xs font-semibold px-2.5 py-1 rounded-lg bg-sky-500/10 text-sky-400 border border-sky-500/20">
                                <i class="pi pi-clock text-[11px]"></i>
                                Turno #{{ turnoActual.turno_id }}
                            </span>
                            <span v-if="almacenVenta"
                                class="inline-flex items-center gap-1.5 text-xs font-semibold px-2.5 py-1 rounded-lg bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                                <i class="pi pi-warehouse text-[11px]"></i>
                                {{ almacenVenta.nombre }}
                            </span>
                            <span class="text-xs font-medium text-slate-500">
                                {{ productosFiltrados.length }} resultados
                            </span>
                        </div>
                    </div>
                </div>

                <div v-if="loading" class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-3.5">
                    <div v-for="n in 8" :key="n" class="h-56 rounded-2xl bg-[#111827] border border-slate-800/60 animate-pulse"></div>
                </div>

                <div v-else-if="productosFiltrados.length === 0" class="rounded-2xl border border-dashed border-slate-800 bg-[#111827]/60 py-16 px-6 text-center">
                    <div class="h-14 w-14 rounded-2xl bg-slate-800/60 text-slate-500 flex items-center justify-center mx-auto mb-3">
                        <i class="pi pi-box text-2xl"></i>
                    </div>
                    <p class="text-sm font-bold text-slate-300">Sin coincidencias</p>
                    <p class="text-xs text-slate-500 mt-1">Prueba con otro término o revisa el filtro de stock</p>
                </div>

                <div v-else class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-3.5">
                    <button
                        v-for="prod in productosFiltrados"
                        :key="prod.producto_id"
                        @click="agregarAlCarrito(prod)"
                        :disabled="prod.stock <= 0 || !almacenVenta || !turnoActual"
                        :class="[
                            'group relative text-left rounded-2xl border overflow-hidden transition-all duration-150 flex flex-col',
                            prod.stock <= 0 || !almacenVenta || !turnoActual
                                ? 'bg-[#0F1624]/60 border-slate-800/50 opacity-40 grayscale cursor-not-allowed'
                                : cantidadEnCarrito(prod.producto_id) > 0
                                    ? 'bg-emerald-500/10 border-emerald-500/60 shadow-lg shadow-emerald-950/40 cursor-pointer active:scale-[0.97]'
                                    : 'bg-[#111827] border-slate-800/80 hover:border-emerald-500/40 hover:bg-[#151E31] shadow-md shadow-black/20 cursor-pointer active:scale-[0.97]'
                        ]"
                    >
                        <div class="relative w-full aspect-[4/3] bg-[#0F1624] overflow-hidden border-b border-slate-800/80">
                            <img
                                v-if="urlFoto(prod)"
                                :src="urlFoto(prod)"
                                :alt="prod.nombre"
                                loading="lazy"
                                class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
                                @error="marcarFotoFallida(prod.producto_id)"
                            />
                            <div v-else class="h-full w-full flex items-center justify-center bg-emerald-500/5">
                                <span class="text-4xl font-black text-emerald-400/60">
                                    {{ inicial(prod.nombre) }}
                                </span>
                            </div>

                            <span :class="[
                                'absolute top-2 left-2 inline-flex items-center gap-1.5 text-[11px] font-bold px-2 py-0.5 rounded-md border backdrop-blur-sm',
                                prod.stock > 5
                                    ? 'bg-[#090D16]/80 text-slate-200 border-slate-700'
                                    : prod.stock > 0
                                        ? 'bg-amber-950/70 text-amber-300 border-amber-500/30'
                                        : 'bg-rose-950/70 text-rose-300 border-rose-500/30'
                            ]">
                                <span :class="[
                                    'h-1.5 w-1.5 rounded-full',
                                    prod.stock > 5 ? 'bg-emerald-400' : prod.stock > 0 ? 'bg-amber-400' : 'bg-rose-400'
                                ]"></span>
                                {{ prod.stock }}
                            </span>

                            <span
                                v-if="cantidadEnCarrito(prod.producto_id) > 0"
                                class="absolute top-2 right-2 h-6 min-w-[24px] px-1.5 rounded-lg bg-emerald-500 text-slate-950 text-xs font-extrabold flex items-center justify-center shadow-md"
                            >
                                ×{{ cantidadEnCarrito(prod.producto_id) }}
                            </span>
                        </div>

                        <div class="p-3 flex flex-col flex-1 justify-between gap-2 w-full">
                            <div>
                                <p class="font-semibold text-sm text-slate-100 line-clamp-2 leading-snug">
                                    {{ prod.nombre }}
                                </p>
                                <p v-if="prod.codigo_barras" class="text-[11px] font-mono text-slate-500 mt-1 truncate">
                                    {{ prod.codigo_barras }}
                                </p>
                            </div>

                            <div class="flex items-end justify-between w-full pt-2 border-t border-slate-800/80">
                                <span class="text-lg font-black text-white tabular-nums tracking-tight">
                                    {{ formatCurrency(prod.precio) }}
                                </span>
                                <span :class="[
                                    'h-7 w-7 rounded-lg flex items-center justify-center transition-colors',
                                    cantidadEnCarrito(prod.producto_id) > 0
                                        ? 'bg-emerald-500 text-slate-950'
                                        : 'bg-slate-800/80 text-slate-400 group-hover:bg-emerald-500 group-hover:text-slate-950'
                                ]">
                                    <i class="pi pi-plus text-[11px]"></i>
                                </span>
                            </div>
                        </div>
                    </button>
                </div>
            </div>

            <div class="lg:col-span-4 rounded-3xl bg-[#111827] text-slate-100 shadow-2xl shadow-black/40 border border-slate-800/90 flex flex-col overflow-hidden sticky top-6">
                <div class="px-5 py-4 border-b border-slate-800/80 flex items-center justify-between bg-[#0F1624]">
                    <div class="flex items-center gap-3">
                        <div class="h-9 w-9 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 flex items-center justify-center">
                            <i class="pi pi-shopping-cart text-sm"></i>
                        </div>
                        <div>
                            <h2 class="font-bold text-sm text-white leading-tight">Terminal de Cobro</h2>
                            <p class="text-[11px] text-slate-400">
                                {{ almacenVenta ? `${almacenVenta.nombre} · ` : '' }}{{ totalArticulos }} artículos en orden
                            </p>
                        </div>
                    </div>
                    <button
                        v-if="carrito.length > 0"
                        @click="limpiarCarrito"
                        title="Vaciar orden"
                        class="h-8 w-8 rounded-xl text-slate-500 hover:text-rose-400 hover:bg-rose-500/10 border border-transparent hover:border-rose-500/20 flex items-center justify-center transition-colors cursor-pointer"
                    >
                        <i class="pi pi-trash text-sm"></i>
                    </button>
                </div>

                <div class="p-3 space-y-2 max-h-[320px] min-h-[200px] overflow-y-auto">
                    <div v-if="carrito.length === 0" class="h-[180px] flex flex-col items-center justify-center text-center px-4">
                        <div class="h-12 w-12 rounded-2xl bg-[#0F1624] border border-slate-800 text-slate-500 flex items-center justify-center mb-3">
                            <i class="pi pi-barcode text-xl"></i>
                        </div>
                        <p class="text-sm font-semibold text-slate-300">Orden vacía</p>
                        <p class="text-xs text-slate-500 mt-1">Selecciona productos o escanea un código</p>
                    </div>

                    <div
                        v-for="item in carrito"
                        :key="item.producto_id"
                        class="p-2.5 rounded-2xl bg-[#0F1624] border border-slate-800/80 flex items-center justify-between gap-2"
                    >
                        <div class="h-10 w-10 rounded-xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400 font-bold text-sm shrink-0 overflow-hidden">
                            <img
                                v-if="urlFoto(item)"
                                :src="urlFoto(item)"
                                :alt="item.nombre"
                                class="h-full w-full object-cover"
                                @error="marcarFotoFallida(item.producto_id)"
                            />
                            <span v-else>{{ inicial(item.nombre) }}</span>
                        </div>

                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-bold text-slate-200 truncate">
                                {{ item.nombre }}
                            </p>
                            <p class="text-[11px] text-slate-500 tabular-nums mt-0.5">
                                {{ formatCurrency(item.precio) }} c/u
                            </p>
                        </div>

                        <div class="flex items-center gap-1 bg-[#090D16] p-1 rounded-xl border border-slate-800">
                            <button
                                @click="cambiarCantidad(item, -1)"
                                class="h-6 w-6 rounded-lg bg-slate-800/60 hover:bg-rose-500/20 text-slate-400 hover:text-rose-400 flex items-center justify-center transition-colors cursor-pointer"
                            >
                                <i class="pi pi-minus text-[9px]"></i>
                            </button>
                            <span class="w-6 text-center text-xs font-bold text-white tabular-nums">
                                {{ item.cantidad }}
                            </span>
                            <button
                                @click="cambiarCantidad(item, 1)"
                                class="h-6 w-6 rounded-lg bg-slate-800/60 hover:bg-emerald-500/20 text-slate-400 hover:text-emerald-400 flex items-center justify-center transition-colors cursor-pointer"
                            >
                                <i class="pi pi-plus text-[9px]"></i>
                            </button>
                        </div>

                        <div class="text-right w-20">
                            <span class="text-sm font-bold text-emerald-400 tabular-nums">
                                {{ formatCurrency(item.precio * item.cantidad) }}
                            </span>
                        </div>
                    </div>
                </div>

                <div class="p-5 bg-[#0F1624] border-t border-slate-800/80 space-y-4">
                    <div class="flex items-end justify-between">
                        <span class="text-[11px] font-bold uppercase tracking-widest text-slate-400">Total</span>
                        <span class="text-3xl font-black text-white tabular-nums tracking-tight leading-none">
                            {{ formatCurrency(total) }}
                        </span>
                    </div>

                    <div class="space-y-2.5">
                        <div class="flex items-center justify-between">
                            <label class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                Efectivo recibido
                            </label>
                            <span v-if="total > 0 && pagoCon !== null" :class="[
                                'text-xs font-bold tabular-nums',
                                diferenciaPago >= 0 ? 'text-emerald-400' : 'text-amber-400'
                            ]">
                                {{ diferenciaPago >= 0 ? `Cambio: ${formatCurrency(diferenciaPago)}` : `Faltan: ${formatCurrency(Math.abs(diferenciaPago))}` }}
                            </span>
                        </div>

                        <InputNumber
                            v-model="pagoCon"
                            mode="currency"
                            currency="MXN"
                            locale="es-MX"
                            :min="0"
                            placeholder="$0.00"
                            class="w-full"
                            inputClass="w-full !bg-[#090D16] !border-slate-800 !text-white !font-bold !text-lg !rounded-xl !py-2.5 tabular-nums focus:!border-emerald-500"
                            @keyup.enter="cobrar"
                        />

                        <div v-if="total > 0" class="grid grid-cols-5 gap-1.5">
                            <button
                                type="button"
                                @click="pagoCon = total"
                                class="py-2 rounded-xl text-[11px] font-bold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 hover:bg-emerald-500/20 transition-colors cursor-pointer"
                            >
                                Exacto
                            </button>
                            <button
                                v-for="monto in denominaciones"
                                :key="monto"
                                type="button"
                                @click="pagoCon = monto"
                                class="py-2 rounded-xl text-[11px] font-bold bg-[#111827] text-slate-300 border border-slate-800 hover:border-emerald-500/40 hover:text-emerald-400 transition-colors tabular-nums cursor-pointer"
                            >
                                ${{ monto }}
                            </button>
                        </div>
                    </div>

                    <button
                        type="button"
                        :disabled="!puedeCobrar || saving"
                        @click="cobrar"
                        :class="[
                            'w-full py-3.5 px-4 rounded-2xl font-extrabold text-sm flex items-center justify-center gap-2 transition-all',
                            puedeCobrar && !saving
                                ? 'bg-emerald-600 hover:bg-emerald-500 text-white shadow-lg shadow-emerald-950/60 active:scale-[0.98] cursor-pointer'
                                : 'bg-slate-800/80 text-slate-500 cursor-not-allowed'
                        ]"
                    >
                        <i :class="saving ? 'pi pi-spin pi-spinner' : 'pi pi-check-circle'"></i>
                        <span>{{ saving ? 'Procesando...' : `Cobrar ${formatCurrency(total)}` }}</span>
                        <kbd v-if="puedeCobrar && !saving" class="ml-1 px-1.5 py-0.5 text-[10px] font-mono bg-black/20 rounded">F9</kbd>
                    </button>
                </div>
            </div>
        </div>

        <Dialog v-model:visible="ticketDialog" modal :closable="false" :style="{ width: '90vw', maxWidth: '380px' }">
            <template #header>
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 flex items-center justify-center">
                        <i class="pi pi-check-circle text-lg" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-white">Venta registrada</h2>
                        <p class="text-xs text-slate-400">Folio #{{ ultimaVenta?.venta_id }}</p>
                    </div>
                </div>
            </template>

            <div v-if="ultimaVenta" class="bg-[#090D16] rounded-xl p-4 space-y-2.5 text-sm border border-slate-800 tabular-nums">
                <div class="flex justify-between text-slate-400">
                    <span>Total</span>
                    <span class="font-bold text-white">{{ formatCurrency(ultimaVenta.total) }}</span>
                </div>
                <div class="flex justify-between text-slate-400">
                    <span>Pago con</span>
                    <span class="text-slate-200">{{ formatCurrency(ultimaVenta.pago_con) }}</span>
                </div>
                <div class="flex justify-between text-slate-400 pt-2.5 border-t border-slate-800">
                    <span>Cambio</span>
                    <span class="font-bold text-emerald-400 text-base">{{ formatCurrency(ultimaVenta.cambio) }}</span>
                </div>
            </div>

            <template #footer>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800 mt-2">
                    <Button label="Cerrar" text severity="secondary" @click="cerrarTicket" />
                    <Button label="Imprimir ticket" icon="pi pi-print"
                        class="bg-emerald-600 hover:bg-emerald-500 border-none text-white"
                        @click="imprimirRecibo(ultimaVenta)" />
                </div>
            </template>
        </Dialog>
    </div>
</template>