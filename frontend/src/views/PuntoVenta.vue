<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import Button from 'primevue/button'
import InputNumber from 'primevue/inputnumber'
import InputText from 'primevue/inputtext'
import Dialog from 'primevue/dialog'
import Toast from 'primevue/toast'
import DialogHandler from '@/Helpers/DialogHandler'
import ProductoService from '@/Services/ProductoService'
import AlmacenService from '@/Services/AlmacenService'
import MovimientoService from '@/Services/MovimientoService'
import VentaService from '@/Services/VentaService'
import TurnoCajaService from '@/Services/TurnoCajaService'
import { getFotoProductoUrl } from '@/Helpers/fotoProducto'
import { abrirPdf, normalizarErrorBlob } from '@/Helpers/Archivos'

const dialogHandler = new DialogHandler()

const productos = ref([])
const almacenVenta = ref(null)
const turnoActual = ref(null)
const sinAlmacenVenta = ref(false)
const loading = ref(false)
const saving = ref(false)
const busqueda = ref('')
const filtroStock = ref('todos')
const filtroCategoria = ref(null)
const carrito = ref([])
const searchInputRef = ref(null)
const fotosFallidas = ref(new Set())

const ticketDialog = ref(false)
const ultimaVenta = ref(null)
const imprimiendo = ref(false)

// Pagos
const metodosPago = [
    { id: 'EFECTIVO', label: 'Efectivo', icon: 'pi pi-money-bill' },
    { id: 'TARJETA', label: 'Tarjeta', icon: 'pi pi-credit-card' },
    { id: 'TRANSFERENCIA', label: 'Transferencia', icon: 'pi pi-arrow-right-arrow-left' },
    { id: 'MIXTO', label: 'Mixto', icon: 'pi pi-th-large' }
]
const metodoPago = ref('EFECTIVO')
const pagoCon = ref(null)
const pagoMixto = ref({ EFECTIVO: null, TARJETA: null, TRANSFERENCIA: null })
const referenciaPago = ref('')

// Descuentos
const descuentoGlobal = ref(0)
const descuentoDialog = ref(false)
const descuentoForm = ref({ objetivo: null, tipo: 'monto', valor: null })

const denominaciones = [50, 100, 200, 500]

const round2 = (n) => Math.round((Number(n) || 0) * 100) / 100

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

// Stock bajo = en o por debajo del mínimo configurado; si no hay mínimo se usa 5
const limiteBajo = (p) => (Number(p.stock_minimo) > 0 ? Number(p.stock_minimo) : 5)
const esStockBajo = (p) => p.stock > 0 && p.stock <= limiteBajo(p)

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
            iva_porcentaje: Number(p.iva_porcentaje ?? 16),
            stock_minimo: Number(p.stock_minimo) || 0,
            stock: asignado ? (stockMapa[p.producto_id] ?? 0) : 0
        }))
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        loading.value = false
    }
}

const categorias = computed(() => {
    const mapa = new Map()
    for (const p of productos.value) {
        if (p.categoria_id && !mapa.has(p.categoria_id)) {
            mapa.set(p.categoria_id, { id: p.categoria_id, nombre: p.categoria, color: p.categoria_color })
        }
    }
    return [...mapa.values()].sort((a, b) => a.nombre.localeCompare(b.nombre))
})

const productosFiltrados = computed(() => {
    const q = busqueda.value.trim().toLowerCase()
    return productos.value.filter(p => {
        if (filtroCategoria.value && p.categoria_id !== filtroCategoria.value) return false
        if (filtroStock.value === 'disponibles' && p.stock <= 0) return false
        if (filtroStock.value === 'bajo' && !esStockBajo(p)) return false
        if (!q) return true
        return p.nombre.toLowerCase().includes(q) ||
            (p.codigo_barras && p.codigo_barras.toLowerCase().includes(q))
    })
})

// ---- Totales ----
const importeLinea = (item) => round2(item.precio * item.cantidad)
const netoLinea = (item) => round2(importeLinea(item) - (item.descuento || 0))

const subtotal = computed(() => round2(carrito.value.reduce((acc, i) => acc + importeLinea(i), 0)))
const descuentoLineas = computed(() => round2(carrito.value.reduce((acc, i) => acc + (i.descuento || 0), 0)))
const totalSinGlobal = computed(() => round2(subtotal.value - descuentoLineas.value))
const descuentoGlobalAplicado = computed(() => Math.min(round2(descuentoGlobal.value), totalSinGlobal.value))
const descuentoTotal = computed(() => round2(descuentoLineas.value + descuentoGlobalAplicado.value))
const total = computed(() => round2(totalSinGlobal.value - descuentoGlobalAplicado.value))

// IVA contenido en el precio (estimado; el servidor hace el cálculo definitivo)
const ivaIncluido = computed(() => {
    if (totalSinGlobal.value <= 0) return 0
    const factor = total.value / totalSinGlobal.value
    return round2(carrito.value.reduce((acc, i) => {
        const tasa = Number(i.iva_porcentaje) || 0
        const final = netoLinea(i) * factor
        return acc + (tasa > 0 ? final - final / (1 + tasa / 100) : 0)
    }, 0))
})

const totalArticulos = computed(() => carrito.value.reduce((acc, item) => acc + item.cantidad, 0))

// ---- Pagos ----
const pagosPayload = computed(() => {
    const referencia = referenciaPago.value?.trim() || null
    if (metodoPago.value === 'EFECTIVO') {
        return [{ metodo: 'EFECTIVO', monto: Number(pagoCon.value) || 0 }]
    }
    if (metodoPago.value === 'TARJETA' || metodoPago.value === 'TRANSFERENCIA') {
        return [{ metodo: metodoPago.value, monto: total.value, referencia }]
    }
    return Object.entries(pagoMixto.value)
        .filter(([, monto]) => Number(monto) > 0)
        .map(([metodo, monto]) => ({ metodo, monto: Number(monto), referencia: metodo === 'EFECTIVO' ? null : referencia }))
})

const montoNoEfectivo = computed(() => round2(pagosPayload.value
    .filter(p => p.metodo !== 'EFECTIVO')
    .reduce((acc, p) => acc + p.monto, 0)))
const montoEfectivo = computed(() => round2(pagosPayload.value
    .filter(p => p.metodo === 'EFECTIVO')
    .reduce((acc, p) => acc + p.monto, 0)))
const faltaEnEfectivo = computed(() => round2(total.value - montoNoEfectivo.value))
const diferenciaPago = computed(() => round2(montoEfectivo.value - faltaEnEfectivo.value))

const errorPago = computed(() => {
    if (!carrito.value.length) return ''
    if (montoNoEfectivo.value > total.value) return 'Tarjeta y transferencia no pueden superar el total'
    if (diferenciaPago.value < 0) return `Faltan ${formatCurrency(Math.abs(diferenciaPago.value))}`
    return ''
})

const puedeCobrar = computed(() => {
    return Boolean(almacenVenta.value) && Boolean(turnoActual.value) && carrito.value.length > 0 &&
        pagosPayload.value.length > 0 && !errorPago.value
})

const seleccionarMetodo = (id) => {
    metodoPago.value = id
    if (id === 'MIXTO') {
        pagoMixto.value = { EFECTIVO: null, TARJETA: null, TRANSFERENCIA: null }
    }
}

const completarMixtoEnEfectivo = () => {
    const otros = round2((Number(pagoMixto.value.TARJETA) || 0) + (Number(pagoMixto.value.TRANSFERENCIA) || 0))
    pagoMixto.value.EFECTIVO = Math.max(0, round2(total.value - otros))
}

// ---- Carrito ----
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
            iva_porcentaje: Number(producto.iva_porcentaje) || 0,
            stock: Number(producto.stock),
            cantidad: 1,
            descuento: 0
        })
    }
}

// Busca un código exacto; si no existe y el texto solo coincide con un producto, agrega ese
const procesarCodigo = (codigo) => {
    const limpio = codigo.trim()
    if (!limpio) return false

    const exacto = productos.value.find(p => p.codigo_barras && p.codigo_barras === limpio)
    if (exacto) {
        agregarAlCarrito(exacto)
        return true
    }
    return false
}

const buscarPorBarcode = () => {
    const codigo = busqueda.value.trim()
    if (!codigo) return

    if (procesarCodigo(codigo)) {
        busqueda.value = ''
    } else if (productosFiltrados.value.length === 1) {
        agregarAlCarrito(productosFiltrados.value[0])
        busqueda.value = ''
    } else if (productosFiltrados.value.length === 0) {
        dialogHandler.showError(`No hay ningún producto con el código "${codigo}"`)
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
    // Si baja la cantidad, el descuento no puede superar el nuevo importe
    item.descuento = Math.min(item.descuento || 0, importeLinea(item))
}

const quitarDelCarrito = (producto_id) => {
    carrito.value = carrito.value.filter(i => i.producto_id !== producto_id)
}

const limpiarCarrito = () => {
    carrito.value = []
    pagoCon.value = null
    pagoMixto.value = { EFECTIVO: null, TARJETA: null, TRANSFERENCIA: null }
    referenciaPago.value = ''
    descuentoGlobal.value = 0
    metodoPago.value = 'EFECTIVO'
}

// ---- Descuentos ----
const abrirDescuento = (item = null) => {
    const actual = item ? (item.descuento || 0) : descuentoGlobal.value
    descuentoForm.value = { objetivo: item, tipo: 'monto', valor: actual || null }
    descuentoDialog.value = true
}

const baseDescuento = computed(() => {
    const item = descuentoForm.value.objetivo
    return item ? importeLinea(item) : totalSinGlobal.value
})

const montoDescuentoForm = computed(() => {
    const valor = Number(descuentoForm.value.valor) || 0
    const monto = descuentoForm.value.tipo === 'porcentaje' ? baseDescuento.value * valor / 100 : valor
    return round2(Math.min(Math.max(monto, 0), baseDescuento.value))
})

const aplicarDescuento = () => {
    const item = descuentoForm.value.objetivo
    if (item) {
        item.descuento = montoDescuentoForm.value
    } else {
        descuentoGlobal.value = montoDescuentoForm.value
    }
    descuentoDialog.value = false
}

const quitarDescuento = () => {
    descuentoForm.value.valor = 0
    aplicarDescuento()
}

// ---- Cobro ----
const cobrar = async () => {
    if (!puedeCobrar.value || saving.value) return

    saving.value = true
    try {
        const payload = {
            items: carrito.value.map(i => ({
                producto_id: i.producto_id,
                cantidad: i.cantidad,
                descuento: i.descuento || 0
            })),
            descuento_global: descuentoGlobalAplicado.value,
            pagos: pagosPayload.value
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

const imprimirTicket = async (venta) => {
    if (!venta) return
    imprimiendo.value = true
    try {
        const res = await VentaService.ticket(venta.venta_id)
        abrirPdf(res.data)
    } catch (e) {
        dialogHandler.handleError(await normalizarErrorBlob(e))
    } finally {
        imprimiendo.value = false
    }
}

// ---- Lector de código de barras USB ----
// El lector "teclea" el código muy rápido y termina con Enter. Si el foco no está en
// ningún campo de texto, se capturan esas teclas y se agrega el producto directamente.
let bufferLector = ''
let ultimaTecla = 0

const esCampoEditable = (el) => {
    if (!el) return false
    const tag = el.tagName
    return tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || el.isContentEditable
}

const handleKeydown = (e) => {
    if (e.key === 'F2') {
        e.preventDefault()
        searchInputRef.value?.focus()
        return
    }
    if (e.key === 'F9' && puedeCobrar.value) {
        e.preventDefault()
        cobrar()
        return
    }

    if (esCampoEditable(e.target) || descuentoDialog.value || ticketDialog.value) return
    if (e.ctrlKey || e.altKey || e.metaKey) return

    const ahora = performance.now()
    if (ahora - ultimaTecla > 80) bufferLector = ''
    ultimaTecla = ahora

    if (e.key === 'Enter') {
        if (bufferLector.length >= 3) {
            e.preventDefault()
            const codigo = bufferLector
            if (!procesarCodigo(codigo)) {
                dialogHandler.showError(`No hay ningún producto con el código "${codigo}"`)
            }
        }
        bufferLector = ''
        return
    }

    if (e.key.length === 1) bufferLector += e.key
}

const formatCurrency = (value) => {
    return Number(value || 0).toLocaleString('es-MX', { style: 'currency', currency: 'MXN' })
}

const nombreMetodo = (metodo) => metodosPago.find(m => m.id === metodo)?.label || metodo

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
                            placeholder="Escanea con el lector o busca por nombre / código..."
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

                <div v-if="categorias.length" class="flex items-center gap-1.5 overflow-x-auto pb-1 -mt-2">
                    <button
                        type="button"
                        @click="filtroCategoria = null"
                        :class="[
                            'shrink-0 px-3 py-1.5 rounded-lg text-xs font-semibold border transition-all cursor-pointer',
                            !filtroCategoria
                                ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30'
                                : 'bg-[#0F1624] text-slate-400 border-slate-800 hover:text-slate-200'
                        ]"
                    >
                        Todas las categorías
                    </button>
                    <button
                        v-for="cat in categorias"
                        :key="cat.id"
                        type="button"
                        @click="filtroCategoria = filtroCategoria === cat.id ? null : cat.id"
                        :class="[
                            'shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold border transition-all cursor-pointer',
                            filtroCategoria === cat.id
                                ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30'
                                : 'bg-[#0F1624] text-slate-400 border-slate-800 hover:text-slate-200'
                        ]"
                    >
                        <span class="h-2 w-2 rounded-full" :style="{ backgroundColor: cat.color || '#64748b' }"></span>
                        {{ cat.nombre }}
                    </button>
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
                                prod.stock <= 0
                                    ? 'bg-rose-950/70 text-rose-300 border-rose-500/30'
                                    : esStockBajo(prod)
                                        ? 'bg-amber-950/70 text-amber-300 border-amber-500/30'
                                        : 'bg-[#090D16]/80 text-slate-200 border-slate-700'
                            ]">
                                <span :class="[
                                    'h-1.5 w-1.5 rounded-full',
                                    prod.stock <= 0 ? 'bg-rose-400' : esStockBajo(prod) ? 'bg-amber-400' : 'bg-emerald-400'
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
                            <button
                                type="button"
                                @click="abrirDescuento(item)"
                                :class="[
                                    'mt-0.5 text-[10px] font-semibold inline-flex items-center gap-1 cursor-pointer',
                                    item.descuento > 0 ? 'text-amber-400' : 'text-slate-500 hover:text-slate-300'
                                ]"
                            >
                                <i class="pi pi-percentage text-[9px]"></i>
                                {{ item.descuento > 0 ? `-${formatCurrency(item.descuento)}` : 'Descuento' }}
                            </button>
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
                            <span class="text-sm font-bold text-emerald-400 tabular-nums block">
                                {{ formatCurrency(netoLinea(item)) }}
                            </span>
                            <span v-if="item.descuento > 0" class="text-[10px] text-slate-500 line-through tabular-nums">
                                {{ formatCurrency(importeLinea(item)) }}
                            </span>
                        </div>
                    </div>
                </div>

                <div class="p-5 bg-[#0F1624] border-t border-slate-800/80 space-y-4">
                    <div class="space-y-1.5 text-xs tabular-nums">
                        <div class="flex justify-between text-slate-400">
                            <span>Subtotal</span>
                            <span class="text-slate-200">{{ formatCurrency(subtotal) }}</span>
                        </div>
                        <div class="flex justify-between items-center text-slate-400">
                            <button
                                type="button"
                                :disabled="!carrito.length"
                                @click="abrirDescuento()"
                                class="inline-flex items-center gap-1 hover:text-amber-300 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
                            >
                                <i class="pi pi-percentage text-[10px]"></i>
                                Descuentos
                                <span v-if="descuentoGlobalAplicado > 0" class="text-[10px] text-amber-400">
                                    (general {{ formatCurrency(descuentoGlobalAplicado) }})
                                </span>
                            </button>
                            <span :class="descuentoTotal > 0 ? 'text-amber-400' : 'text-slate-500'">
                                -{{ formatCurrency(descuentoTotal) }}
                            </span>
                        </div>
                        <div class="flex justify-between text-slate-500">
                            <span>IVA incluido</span>
                            <span>{{ formatCurrency(ivaIncluido) }}</span>
                        </div>
                    </div>

                    <div class="flex items-end justify-between pt-3 border-t border-slate-800/80">
                        <span class="text-[11px] font-bold uppercase tracking-widest text-slate-400">Total</span>
                        <span class="text-3xl font-black text-white tabular-nums tracking-tight leading-none">
                            {{ formatCurrency(total) }}
                        </span>
                    </div>

                    <div class="grid grid-cols-4 gap-1 bg-[#090D16] p-1 rounded-xl border border-slate-800">
                        <button
                            v-for="m in metodosPago"
                            :key="m.id"
                            type="button"
                            @click="seleccionarMetodo(m.id)"
                            :class="[
                                'py-1.5 rounded-lg text-[10px] font-bold flex flex-col items-center gap-0.5 transition-colors cursor-pointer',
                                metodoPago === m.id
                                    ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/30'
                                    : 'text-slate-400 hover:text-slate-200 border border-transparent'
                            ]"
                        >
                            <i :class="[m.icon, 'text-xs']"></i>
                            {{ m.label }}
                        </button>
                    </div>

                    <!-- Efectivo -->
                    <div v-if="metodoPago === 'EFECTIVO'" class="space-y-2.5">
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

                    <!-- Tarjeta / Transferencia -->
                    <div v-else-if="metodoPago === 'TARJETA' || metodoPago === 'TRANSFERENCIA'" class="space-y-2">
                        <div class="flex justify-between text-xs text-slate-400">
                            <span>Se cobra el total con {{ nombreMetodo(metodoPago).toLowerCase() }}</span>
                            <span class="font-bold text-white tabular-nums">{{ formatCurrency(total) }}</span>
                        </div>
                        <InputText
                            v-model="referenciaPago"
                            class="w-full !text-sm"
                            maxlength="100"
                            :placeholder="metodoPago === 'TARJETA' ? 'Autorización / últimos 4 dígitos (opcional)' : 'Referencia de transferencia (opcional)'"
                        />
                    </div>

                    <!-- Mixto -->
                    <div v-else class="space-y-2">
                        <div v-for="metodo in ['TARJETA', 'TRANSFERENCIA', 'EFECTIVO']" :key="metodo"
                            class="flex items-center gap-2">
                            <span class="w-28 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                {{ nombreMetodo(metodo) }}
                            </span>
                            <InputNumber
                                v-model="pagoMixto[metodo]"
                                mode="currency"
                                currency="MXN"
                                locale="es-MX"
                                :min="0"
                                placeholder="$0.00"
                                class="flex-1"
                                inputClass="w-full !py-1.5 !text-sm tabular-nums"
                            />
                        </div>
                        <InputText v-model="referenciaPago" class="w-full !text-sm" maxlength="100"
                            placeholder="Referencia de tarjeta / transferencia (opcional)" />
                        <div class="flex items-center justify-between text-xs">
                            <button type="button" @click="completarMixtoEnEfectivo"
                                class="text-emerald-400 hover:text-emerald-300 font-semibold cursor-pointer">
                                Completar resto en efectivo
                            </button>
                            <span v-if="!errorPago && carrito.length" class="font-bold text-emerald-400 tabular-nums">
                                Cambio: {{ formatCurrency(diferenciaPago) }}
                            </span>
                        </div>
                    </div>

                    <p v-if="errorPago && metodoPago !== 'EFECTIVO'" class="text-xs font-semibold text-amber-400">
                        {{ errorPago }}
                    </p>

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
                <div v-if="Number(ultimaVenta.descuento) > 0" class="flex justify-between text-slate-400">
                    <span>Descuento</span>
                    <span class="text-amber-400">-{{ formatCurrency(ultimaVenta.descuento) }}</span>
                </div>
                <div class="flex justify-between text-slate-400">
                    <span>Total</span>
                    <span class="font-bold text-white">{{ formatCurrency(ultimaVenta.total) }}</span>
                </div>
                <div v-for="pago in ultimaVenta.pagos" :key="pago.pago_id" class="flex justify-between text-slate-400">
                    <span>{{ nombreMetodo(pago.metodo) }}</span>
                    <span class="text-slate-200">{{ formatCurrency(pago.monto) }}</span>
                </div>
                <div class="flex justify-between text-slate-400">
                    <span>Recibido</span>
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
                    <Button label="Imprimir ticket" icon="pi pi-print" :loading="imprimiendo"
                        class="bg-emerald-600 hover:bg-emerald-500 border-none text-white"
                        @click="imprimirTicket(ultimaVenta)" />
                </div>
            </template>
        </Dialog>

        <Dialog v-model:visible="descuentoDialog" modal :closable="false" :style="{ width: '90vw', maxWidth: '380px' }">
            <template #header>
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-xl bg-amber-500/10 border border-amber-500/20 text-amber-400 flex items-center justify-center">
                        <i class="pi pi-percentage text-lg" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-white">
                            {{ descuentoForm.objetivo ? 'Descuento al producto' : 'Descuento general' }}
                        </h2>
                        <p class="text-xs text-slate-400">
                            {{ descuentoForm.objetivo ? descuentoForm.objetivo.nombre : 'Se reparte entre todos los productos' }}
                            · Base {{ formatCurrency(baseDescuento) }}
                        </p>
                    </div>
                </div>
            </template>

            <div class="space-y-4 pt-2">
                <div class="grid grid-cols-2 gap-1 bg-[#090D16] p-1 rounded-xl border border-slate-800">
                    <button type="button" @click="descuentoForm.tipo = 'monto'" :class="[
                        'py-1.5 rounded-lg text-xs font-bold cursor-pointer',
                        descuentoForm.tipo === 'monto' ? 'bg-amber-500/15 text-amber-300' : 'text-slate-400'
                    ]">Monto ($)</button>
                    <button type="button" @click="descuentoForm.tipo = 'porcentaje'" :class="[
                        'py-1.5 rounded-lg text-xs font-bold cursor-pointer',
                        descuentoForm.tipo === 'porcentaje' ? 'bg-amber-500/15 text-amber-300' : 'text-slate-400'
                    ]">Porcentaje (%)</button>
                </div>

                <InputNumber v-if="descuentoForm.tipo === 'monto'" v-model="descuentoForm.valor" mode="currency"
                    currency="MXN" locale="es-MX" :min="0" :max="baseDescuento" class="w-full" inputClass="w-full"
                    autofocus @keyup.enter="aplicarDescuento" />
                <InputNumber v-else v-model="descuentoForm.valor" suffix=" %" :min="0" :max="100"
                    :maxFractionDigits="2" class="w-full" inputClass="w-full" autofocus @keyup.enter="aplicarDescuento" />

                <div class="flex justify-between text-sm tabular-nums px-1">
                    <span class="text-slate-400">Descuento a aplicar</span>
                    <span class="font-bold text-amber-400">-{{ formatCurrency(montoDescuentoForm) }}</span>
                </div>
            </div>

            <template #footer>
                <div class="flex justify-between gap-2 pt-3 border-t border-slate-800 mt-2 w-full">
                    <Button label="Quitar" text severity="danger" @click="quitarDescuento" />
                    <div class="flex gap-2">
                        <Button label="Cancelar" text severity="secondary" @click="descuentoDialog = false" />
                        <Button label="Aplicar" icon="pi pi-check"
                            class="bg-emerald-600 hover:bg-emerald-500 border-none text-white" @click="aplicarDescuento" />
                    </div>
                </div>
            </template>
        </Dialog>
    </div>
</template>