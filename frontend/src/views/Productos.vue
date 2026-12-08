<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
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
import CategoriaService from '@/Services/CategoriaService'
import { showConfirmDialog } from '@/Helpers/Dialogs'
import { getFotoProductoUrl } from '@/Helpers/fotoProducto'

const STORAGE_KEY = 'productos_pendientes_sync_v1'

const dialogHandler = new DialogHandler()

const productosServidor = ref([])
const pendientesSync = ref([])
const almacenes = ref([])
const categorias = ref([])
const stockList = ref([])
const loading = ref(false)
const syncing = ref(false)
const dialogVisible = ref(false)
const saving = ref(false)

const fileInput = ref(null)
const cameraInput = ref(null)
const fotoPreview = ref(null)

// Estado de cámara en vivo
const camaraDialogVisible = ref(false)
const videoRef = ref(null)
const canvasRef = ref(null)
const mediaStream = ref(null)
const camarasDisponibles = ref([])
const camaraSeleccionadaId = ref('')
const facingModeActual = ref('environment')
const camaraError = ref('')

const filtroTexto = ref('')
const filtroAlmacen = ref('')
const filtroStock = ref('')
const filtroCategoria = ref('')

const opcionesIva = [
    { value: 16, label: '16 %' },
    { value: 8, label: '8 % (frontera)' },
    { value: 0, label: '0 % / exento' }
]

const formVacio = () => ({
    producto_id: null,
    codigo_barras: '',
    nombre: '',
    precio: null,
    costo: null,
    iva_porcentaje: 16,
    stock_minimo: 0,
    categoria_id: null,
    foto: '',
    fotoArchivo: null,
    fotoBase64: null
})

// Stock bajo = en o por debajo del mínimo; sin mínimo configurado se usa 5
const limiteBajo = (p) => (Number(p.stock_minimo) > 0 ? Number(p.stock_minimo) : 5)
const esStockBajo = (p, stock) => stock <= limiteBajo(p)

const margen = (p) => {
    const precio = Number(p.precio) || 0
    const costo = Number(p.costo) || 0
    if (!precio || !costo) return null
    return Math.round(((precio - costo) / precio) * 1000) / 10
}

const form = ref(formVacio())

const cargarPendientesStorage = () => {
    try {
        const raw = localStorage.getItem(STORAGE_KEY)
        pendientesSync.value = raw ? JSON.parse(raw) : []
    } catch {
        pendientesSync.value = []
    }
}

const guardarPendientesStorage = () => {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(pendientesSync.value))
}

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

const productosCombinados = computed(() => {
    const pendientesMap = new Map(
        pendientesSync.value.map((item) => [String(item.tempId), { ...item, _pendiente: true }])
    )

    const lista = productosServidor.value.map((p) => {
        const pendienteEdit = pendientesSync.value.find(
            (pend) => pend.producto_id && Number(pend.producto_id) === Number(p.producto_id)
        )
        if (pendienteEdit) {
            pendientesMap.delete(String(pendienteEdit.tempId))
            return {
                ...p,
                ...pendienteEdit,
                _pendiente: true
            }
        }
        return { ...p, _pendiente: false }
    })

    return [...Array.from(pendientesMap.values()), ...lista]
})

const almacenSeleccionadoNombre = computed(() => {
    if (!filtroAlmacen.value) return ''
    const alm = almacenes.value.find((a) => Number(a.almacen_id) === Number(filtroAlmacen.value))
    return alm ? alm.nombre : ''
})

const hayFiltrosActivos = computed(() => {
    return Boolean(filtroTexto.value.trim() || filtroAlmacen.value || filtroStock.value || filtroCategoria.value)
})

const productosFiltrados = computed(() => {
    const q = filtroTexto.value.trim().toLowerCase()

    return productosCombinados.value
        .map((p) => {
            const desglose = p.producto_id ? stockPorProducto.value[p.producto_id] || [] : []
            let stockMostrado = Number(p.stock) || 0

            if (filtroAlmacen.value) {
                const match = desglose.find((d) => d.almacen_id === Number(filtroAlmacen.value))
                stockMostrado = match ? match.stock : 0
            }

            return {
                ...p,
                stock_mostrado: stockMostrado,
                desglose_almacenes: desglose
            }
        })
        .filter((p) => {
            if (q) {
                const matchNombre = p.nombre?.toLowerCase().includes(q)
                const matchCodigo = p.codigo_barras?.toLowerCase().includes(q)
                if (!matchNombre && !matchCodigo) return false
            }

            if (filtroCategoria.value === 'sin' && p.categoria_id) return false
            if (filtroCategoria.value && filtroCategoria.value !== 'sin' && Number(p.categoria_id) !== Number(filtroCategoria.value)) return false
            if (filtroStock.value === 'con_stock' && p.stock_mostrado <= 0) return false
            if (filtroStock.value === 'bajo' && !esStockBajo(p, p.stock_mostrado)) return false
            if (filtroStock.value === 'sin_stock' && p.stock_mostrado > 0) return false

            return true
        })
})

const limpiarFiltros = () => {
    filtroTexto.value = ''
    filtroAlmacen.value = ''
    filtroStock.value = ''
    filtroCategoria.value = ''
}

const limpiarPreview = () => {
    if (fotoPreview.value && fotoPreview.value.startsWith('blob:')) {
        URL.revokeObjectURL(fotoPreview.value)
    }
    fotoPreview.value = null
}

const fileToBase64 = (file) =>
    new Promise((resolve, reject) => {
        const reader = new FileReader()
        reader.onload = () => resolve(reader.result)
        reader.onerror = reject
        reader.readAsDataURL(file)
    })

const base64ToFile = (dataUrl, filename = 'producto_pendiente.jpg') => {
    const [header, base64] = dataUrl.split(',')
    const mimeMatch = header.match(/:(.*?);/)
    const mime = mimeMatch ? mimeMatch[1] : 'image/jpeg'
    const binary = atob(base64)
    const bytes = new Uint8Array(binary.length)
    for (let i = 0; i < binary.length; i++) {
        bytes[i] = binary.charCodeAt(i)
    }
    return new File([bytes], filename, { type: mime })
}

const esErrorDeRed = (error) => {
    if (!navigator.onLine) return true
    if (!error?.response) return true
    return error.response.status >= 500 || error.code === 'ERR_NETWORK'
}

const construirPayload = (item) => {
    const nombreLimpio = item.nombre?.trim()
    const codigoLimpio = item.codigo_barras?.trim() || null
    const archivo =
        item.fotoArchivo ||
        (item.fotoBase64 ? base64ToFile(item.fotoBase64, item.fotoNombre || 'producto.jpg') : null)

    if (archivo) {
        const fd = new FormData()
        if (item.producto_id) fd.append('producto_id', item.producto_id)
        fd.append('nombre', nombreLimpio)
        if (codigoLimpio) fd.append('codigo_barras', codigoLimpio)
        fd.append('precio', item.precio)
        fd.append('costo', Number(item.costo) || 0)
        fd.append('iva_porcentaje', item.iva_porcentaje ?? 16)
        fd.append('stock_minimo', Number(item.stock_minimo) || 0)
        if (item.categoria_id) fd.append('categoria_id', item.categoria_id)
        fd.append('foto', archivo)
        return fd
    }

    return {
        producto_id: item.producto_id,
        nombre: nombreLimpio,
        codigo_barras: codigoLimpio,
        precio: item.precio,
        costo: Number(item.costo) || 0,
        iva_porcentaje: item.iva_porcentaje ?? 16,
        stock_minimo: Number(item.stock_minimo) || 0,
        categoria_id: item.categoria_id || null
    }
}

const encolarPendiente = (data, tempIdExistente = null) => {
    const tempId = tempIdExistente || `temp_${Date.now()}_${Math.random().toString(36).slice(2, 7)}`
    const registro = {
        tempId,
        producto_id: data.producto_id ?? null,
        codigo_barras: data.codigo_barras?.trim() || null,
        nombre: data.nombre.trim(),
        precio: Number(data.precio),
        costo: Number(data.costo) || 0,
        iva_porcentaje: data.iva_porcentaje ?? 16,
        stock_minimo: Number(data.stock_minimo) || 0,
        categoria_id: data.categoria_id || null,
        stock: Number(data.stock) || 0,
        foto: data.foto || '',
        fotoBase64: data.fotoBase64 || null,
        fotoNombre: data.fotoArchivo?.name || data.fotoNombre || null
    }

    const idx = pendientesSync.value.findIndex(
        (p) =>
            p.tempId === tempId ||
            (registro.producto_id && Number(p.producto_id) === Number(registro.producto_id))
    )

    if (idx >= 0) {
        pendientesSync.value[idx] = registro
    } else {
        pendientesSync.value.unshift(registro)
    }

    guardarPendientesStorage()
    return registro
}

const sincronizarPendientes = async () => {
    if (!navigator.onLine || syncing.value || !pendientesSync.value.length) return

    syncing.value = true
    const restantes = []
    let huboCambios = false

    for (const item of [...pendientesSync.value]) {
        try {
            await ProductoService.post_or_put(construirPayload(item))
            huboCambios = true
        } catch {
            restantes.push(item)
        }
    }

    pendientesSync.value = restantes
    guardarPendientesStorage()
    syncing.value = false

    if (huboCambios) {
        dialogHandler.showSuccess('Productos pendientes sincronizados con el servidor')
        await loadData()
    }
}

const loadData = async () => {
    loading.value = true
    try {
        const [prodRes, almRes, stockRes, catRes] = await Promise.all([
            ProductoService.get(),
            AlmacenService.get(),
            MovimientoService.stock(),
            CategoriaService.get()
        ])
        categorias.value = catRes.data.dataset ?? []
        productosServidor.value = prodRes.data.dataset ?? []
        almacenes.value = almRes.data.dataset ?? []
        stockList.value = stockRes.data.dataset ?? []
    } catch (e) {
        if (!esErrorDeRed(e)) {
            dialogHandler.handleError(e)
        }
    } finally {
        loading.value = false
    }
}

const nuevoProducto = () => {
    limpiarPreview()
    form.value = formVacio()
    dialogVisible.value = true
}

const editarProducto = (producto) => {
    limpiarPreview()
    form.value = {
        producto_id: producto.producto_id ?? null,
        codigo_barras: producto.codigo_barras || '',
        nombre: producto.nombre,
        precio: Number(producto.precio),
        costo: producto.costo !== undefined && producto.costo !== null ? Number(producto.costo) : null,
        iva_porcentaje: producto.iva_porcentaje !== undefined && producto.iva_porcentaje !== null ? Number(producto.iva_porcentaje) : 16,
        stock_minimo: Number(producto.stock_minimo) || 0,
        categoria_id: producto.categoria_id ? Number(producto.categoria_id) : null,
        foto: producto.foto || '',
        fotoArchivo: null,
        fotoBase64: producto.fotoBase64 || null
    }
    fotoPreview.value = producto.fotoBase64 || getFotoProductoUrl(producto.foto)
    dialogVisible.value = true
}

const seleccionarFoto = () => {
    fileInput.value?.click()
}

const aplicarArchivoFoto = async (file) => {
    if (!file) return

    if (!file.type.startsWith('image/')) {
        dialogHandler.showError('Selecciona una imagen válida (JPG, PNG o WEBP)')
        return
    }

    limpiarPreview()
    form.value.fotoArchivo = file
    form.value.fotoBase64 = await fileToBase64(file)
    fotoPreview.value = URL.createObjectURL(file)
}

const onFotoChange = async (event) => {
    const file = event.target.files?.[0]
    await aplicarArchivoFoto(file)
    event.target.value = ''
}

const detenerCamara = () => {
    if (mediaStream.value) {
        mediaStream.value.getTracks().forEach((track) => track.stop())
        mediaStream.value = null
    }
    if (videoRef.value) {
        videoRef.value.srcObject = null
    }
}

const listarCamaras = async () => {
    if (!navigator.mediaDevices?.enumerateDevices) return
    const devices = await navigator.mediaDevices.enumerateDevices()
    camarasDisponibles.value = devices.filter((d) => d.kind === 'videoinput')
}

const iniciarStreamCamara = async (deviceId = '') => {
    camaraError.value = ''
    detenerCamara()

    if (!navigator.mediaDevices?.getUserMedia) {
        camaraError.value = 'La cámara en vivo no está disponible en este contexto. Usa la cámara del sistema.'
        return
    }

    const videoConstraints = deviceId
        ? { deviceId: { exact: deviceId } }
        : { facingMode: facingModeActual.value }

    try {
        const stream = await navigator.mediaDevices.getUserMedia({
            video: videoConstraints,
            audio: false
        })
        mediaStream.value = stream
        if (videoRef.value) {
            videoRef.value.srcObject = stream
        }
        await listarCamaras()
        if (!camaraSeleccionadaId.value && camarasDisponibles.value.length) {
            const trackSettings = stream.getVideoTracks()[0]?.getSettings()
            camaraSeleccionadaId.value = trackSettings?.deviceId || camarasDisponibles.value[0].deviceId
        }
    } catch {
        camaraError.value = 'No se pudo acceder a la cámara. Revisa los permisos o usa la cámara del sistema.'
    }
}

const abrirCamara = async () => {
    if (!navigator.mediaDevices?.getUserMedia) {
        cameraInput.value?.click()
        return
    }
    camaraDialogVisible.value = true
    await iniciarStreamCamara(camaraSeleccionadaId.value)
}

const cerrarCamaraDialog = () => {
    detenerCamara()
    camaraDialogVisible.value = false
}

const alternarCamara = async () => {
    if (camarasDisponibles.value.length > 1) {
        const idx = camarasDisponibles.value.findIndex((c) => c.deviceId === camaraSeleccionadaId.value)
        const next = camarasDisponibles.value[(idx + 1) % camarasDisponibles.value.length]
        camaraSeleccionadaId.value = next.deviceId
        await iniciarStreamCamara(next.deviceId)
    } else {
        facingModeActual.value = facingModeActual.value === 'environment' ? 'user' : 'environment'
        camaraSeleccionadaId.value = ''
        await iniciarStreamCamara()
    }
}

const capturarFotoCamara = async () => {
    const video = videoRef.value
    const canvas = canvasRef.value
    if (!video || !canvas || !video.videoWidth) return

    canvas.width = video.videoWidth
    canvas.height = video.videoHeight
    const ctx = canvas.getContext('2d')
    ctx.drawImage(video, 0, 0, canvas.width, canvas.height)

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.88))
    if (!blob) return

    const archivo = new File([blob], `producto_${Date.now()}.jpg`, { type: 'image/jpeg' })
    await aplicarArchivoFoto(archivo)
    cerrarCamaraDialog()
}

const guardarProducto = async () => {
    if (!form.value.nombre?.trim() || form.value.precio === null) {
        dialogHandler.showError('Nombre y precio son obligatorios')
        return
    }

    if (form.value.costo && Number(form.value.costo) > Number(form.value.precio)) {
        const seguir = await showConfirmDialog('Costo mayor al precio', 'Este producto se vendería con pérdida. ¿Guardar de todos modos?')
        if (!seguir) return
    }

    saving.value = true

    try {
        if (!navigator.onLine) {
            encolarPendiente(form.value)
            dialogHandler.showSuccess('Sin conexión: producto guardado localmente hasta sincronizar')
            dialogVisible.value = false
            limpiarPreview()
            return
        }

        await ProductoService.post_or_put(construirPayload(form.value))

        pendientesSync.value = pendientesSync.value.filter(
            (p) => !(form.value.producto_id && Number(p.producto_id) === Number(form.value.producto_id))
        )
        guardarPendientesStorage()

        dialogHandler.showSuccess('Producto guardado correctamente')
        dialogVisible.value = false
        limpiarPreview()
        await loadData()
    } catch (e) {
        if (esErrorDeRed(e)) {
            encolarPendiente(form.value)
            dialogHandler.showSuccess('No se pudo subir: guardado en local pendiente de envío')
            dialogVisible.value = false
            limpiarPreview()
        } else {
            dialogHandler.handleError(e)
        }
    } finally {
        saving.value = false
    }
}

const eliminarProducto = async (producto) => {
    const confirm = await showConfirmDialog('Eliminar producto', '¿Estás seguro?')
    if (!confirm) return

    if (producto._pendiente && !producto.producto_id) {
        pendientesSync.value = pendientesSync.value.filter((p) => p.tempId !== producto.tempId)
        guardarPendientesStorage()
        dialogHandler.showSuccess('Producto pendiente eliminado de local')
        return
    }

    try {
        await ProductoService.delete({ producto_id: producto.producto_id })
        dialogHandler.showSuccess('Producto eliminado')
        await loadData()
    } catch (e) {
        dialogHandler.handleError(e)
    }
}

const formatCurrency = (value) => {
    return Number(value || 0).toLocaleString('es-MX', { style: 'currency', currency: 'MXN' })
}

onMounted(() => {
    cargarPendientesStorage()
    loadData()
    sincronizarPendientes()
    window.addEventListener('online', sincronizarPendientes)
})

onUnmounted(() => {
    window.removeEventListener('online', sincronizarPendientes)
    detenerCamara()
    limpiarPreview()
})
</script>

<template>
    <div>
        <Toast />

        <div class="space-y-6">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <div>
                    <div class="flex items-center gap-3 flex-wrap">
                        <h1 class="text-2xl font-bold text-white tracking-tight">
                            Productos
                        </h1>
                        <span
                            class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                            {{ productosFiltrados.length }} registrados
                        </span>
                        <span
                            v-if="pendientesSync.length"
                            class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-amber-500/10 text-amber-300 border border-amber-500/30 inline-flex items-center gap-1.5"
                        >
                            <i class="pi pi-cloud-upload text-[11px]"></i>
                            {{ pendientesSync.length }} sin subir
                        </span>
                    </div>
                    <p class="text-sm text-slate-400 mt-1">
                        Gestión de catálogo e inventario por almacén
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <Button
                        v-if="pendientesSync.length"
                        label="Sincronizar ahora"
                        icon="pi pi-sync"
                        :loading="syncing"
                        outlined
                        severity="warning"
                        @click="sincronizarPendientes"
                    />
                    <Button label="Nuevo producto" icon="pi pi-plus"
                        class="bg-emerald-600 hover:bg-emerald-500 border-none text-white shadow-lg shadow-emerald-950/50"
                        @click="nuevoProducto" />
                </div>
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

                <select v-model="filtroCategoria"
                    class="bg-[#111827] border border-slate-800 text-slate-200 text-xs rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                    <option value="">Todas las categorías</option>
                    <option v-for="c in categorias" :key="c.categoria_id" :value="c.categoria_id">
                        {{ c.nombre }}
                    </option>
                    <option value="sin">Sin categoría</option>
                </select>

                <select v-model="filtroStock"
                    class="bg-[#111827] border border-slate-800 text-slate-200 text-xs rounded-xl px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                    <option value="">Cualquier stock</option>
                    <option value="con_stock">Con existencias</option>
                    <option value="bajo">En o bajo el stock mínimo</option>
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
                                    class="h-9 w-9 rounded-xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400 font-bold text-sm shrink-0 overflow-hidden">
                                    <img
                                        v-if="data.fotoBase64 || getFotoProductoUrl(data.foto)"
                                        :src="data.fotoBase64 || getFotoProductoUrl(data.foto)"
                                        :alt="data.nombre"
                                        class="h-full w-full object-cover"
                                    />
                                    <span v-else>
                                        {{ data.nombre.charAt(0).toUpperCase() }}
                                    </span>
                                </div>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-medium text-slate-200">
                                        {{ data.nombre }}
                                    </span>
                                    <span v-if="data.categoria"
                                        class="inline-flex items-center gap-1 text-[10px] font-semibold px-2 py-0.5 rounded-full bg-[#090D16] text-slate-300 border border-slate-800">
                                        <span class="h-1.5 w-1.5 rounded-full" :style="{ backgroundColor: data.categoria_color || '#64748b' }"></span>
                                        {{ data.categoria }}
                                    </span>
                                    <!-- Chivato de estado no subido -->
                                    <span
                                        v-if="data._pendiente"
                                        title="Guardado localmente; pendiente de subir al servidor"
                                        class="inline-flex items-center gap-1 text-[11px] font-semibold px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-300 border border-amber-500/30"
                                    >
                                        <i class="pi pi-exclamation-triangle text-[10px]"></i>
                                        No subido
                                    </span>
                                </div>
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
                            <span class="text-sm font-bold text-emerald-400 block">
                                {{ formatCurrency(data.precio) }}
                            </span>
                            <span v-if="Number(data.costo) > 0" class="text-[11px] text-slate-500">
                                Costo {{ formatCurrency(data.costo) }}
                                <template v-if="margen(data) !== null">
                                    · <span :class="margen(data) < 0 ? 'text-rose-400' : 'text-slate-400'">{{ margen(data) }}%</span>
                                </template>
                            </span>
                        </template>
                    </Column>

                    <Column field="stock_mostrado"
                        :header="filtroAlmacen ? `Stock (${almacenSeleccionadoNombre})` : 'Stock Total'">
                        <template #body="{ data }">
                            <div class="flex flex-col gap-1.5 items-start">
                                <span :class="[
                                    'text-xs font-semibold px-2.5 py-1 rounded-full border',
                                    esStockBajo(data, data.stock_mostrado)
                                        ? 'bg-rose-500/10 text-rose-400 border-rose-500/20'
                                        : 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20'
                                ]">
                                    {{ data.stock_mostrado }} uds.
                                </span>
                                <span v-if="Number(data.stock_minimo) > 0" class="text-[10px] text-slate-500">
                                    Mínimo: {{ data.stock_minimo }}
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
                            Datos generales, foto y precio
                        </p>
                    </div>
                </div>
            </template>

            <div class="space-y-4 pt-2">
                <div class="flex items-center gap-4">
                    <div class="h-14 w-14 rounded-2xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400 font-bold text-lg overflow-hidden shrink-0">
                        <img
                            v-if="fotoPreview"
                            :src="fotoPreview"
                            alt="Vista previa"
                            class="h-full w-full object-cover"
                        />
                        <span v-else>
                            {{ form.nombre?.charAt(0).toUpperCase() || 'P' }}
                        </span>
                    </div>
                    <div class="flex-1">
                        <input
                            ref="fileInput"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="hidden"
                            @change="onFotoChange"
                        />
                        <input
                            ref="cameraInput"
                            type="file"
                            accept="image/*"
                            capture="environment"
                            class="hidden"
                            @change="onFotoChange"
                        />
                        <div class="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                label="Archivo"
                                icon="pi pi-image"
                                size="small"
                                outlined
                                severity="secondary"
                                @click="seleccionarFoto"
                            />
                            <Button
                                type="button"
                                label="Cámara"
                                icon="pi pi-camera"
                                size="small"
                                outlined
                                severity="secondary"
                                @click="abrirCamara"
                            />
                        </div>
                        <p class="text-[11px] text-slate-500 mt-1">
                            JPG, PNG o WEBP (máx. 2 MB)
                        </p>
                    </div>
                </div>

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
                        Categoría <span class="text-slate-500 normal-case font-normal">(opcional)</span>
                    </label>
                    <select v-model="form.categoria_id"
                        class="w-full rounded-lg bg-[#090D16] border border-slate-700 text-slate-200 text-sm px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                        <option :value="null">Sin categoría</option>
                        <option v-for="c in categorias" :key="c.categoria_id" :value="Number(c.categoria_id)">
                            {{ c.nombre }}
                        </option>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                            Precio de venta
                        </label>
                        <InputNumber v-model="form.precio" mode="currency" currency="MXN" locale="es-MX" :min="0"
                            class="w-full" inputClass="w-full" />
                        <p class="text-[10px] text-slate-500 mt-1">IVA incluido</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                            Costo
                        </label>
                        <InputNumber v-model="form.costo" mode="currency" currency="MXN" locale="es-MX" :min="0"
                            class="w-full" inputClass="w-full" placeholder="$0.00" />
                        <p v-if="margen(form) !== null" :class="['text-[10px] mt-1', margen(form) < 0 ? 'text-rose-400' : 'text-emerald-400']">
                            Margen {{ margen(form) }}%
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                            IVA
                        </label>
                        <select v-model="form.iva_porcentaje"
                            class="w-full rounded-lg bg-[#090D16] border border-slate-700 text-slate-200 text-sm px-3 py-2.5 focus:outline-none focus:border-emerald-500">
                            <option v-for="o in opcionesIva" :key="o.value" :value="o.value">{{ o.label }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                            Stock mínimo
                        </label>
                        <InputNumber v-model="form.stock_minimo" :min="0" :useGrouping="false" class="w-full"
                            inputClass="w-full" />
                        <p class="text-[10px] text-slate-500 mt-1">Alerta en el dashboard (0 = sin alerta)</p>
                    </div>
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

        <Dialog
            v-model:visible="camaraDialogVisible"
            modal
            :closable="false"
            :style="{ width: '92vw', maxWidth: '460px' }"
            @hide="detenerCamara"
        >
            <template #header>
                <div class="flex items-center justify-between w-full gap-2">
                    <div class="flex items-center gap-2.5">
                        <i class="pi pi-camera text-emerald-400 text-lg"></i>
                        <h3 class="text-base font-bold text-white">Capturar foto de producto</h3>
                    </div>
                    <Button
                        v-if="camarasDisponibles.length > 1 || navigator.mediaDevices?.getUserMedia"
                        type="button"
                        icon="pi pi-refresh"
                        rounded
                        text
                        severity="secondary"
                        title="Cambiar cámara"
                        @click="alternarCamara"
                    />
                </div>
            </template>

            <div class="space-y-3">
                <div v-if="camarasDisponibles.length > 1">
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1">
                        Dispositivo de cámara
                    </label>
                    <select
                        v-model="camaraSeleccionadaId"
                        class="w-full rounded-lg bg-[#090D16] border border-slate-700 text-slate-200 text-sm px-3 py-2"
                        @change="iniciarStreamCamara(camaraSeleccionadaId)"
                    >
                        <option
                            v-for="(cam, index) in camarasDisponibles"
                            :key="cam.deviceId"
                            :value="cam.deviceId"
                        >
                            {{ cam.label || `Cámara ${index + 1}` }}
                        </option>
                    </select>
                </div>

                <div class="rounded-xl overflow-hidden bg-black border border-slate-800 aspect-video flex items-center justify-center">
                    <video
                        v-show="!camaraError"
                        ref="videoRef"
                        autoplay
                        playsinline
                        muted
                        class="w-full h-full object-cover"
                    ></video>
                    <p v-if="camaraError" class="text-xs text-amber-300 px-4 text-center">
                        {{ camaraError }}
                    </p>
                </div>

                <canvas ref="canvasRef" class="hidden"></canvas>
            </div>

            <template #footer>
                <div class="flex justify-between items-center gap-2 pt-2 border-t border-slate-800">
                    <Button
                        type="button"
                        label="Cámara del sistema"
                        icon="pi pi-mobile"
                        size="small"
                        text
                        severity="secondary"
                        @click="cameraInput?.click()"
                    />
                    <div class="flex gap-2">
                        <Button type="button" label="Cerrar" text severity="secondary" @click="cerrarCamaraDialog" />
                        <Button
                            v-if="!camaraError"
                            type="button"
                            label="Tomar foto"
                            icon="pi pi-check"
                            class="bg-emerald-600 hover:bg-emerald-500 border-none text-white"
                            @click="capturarFotoCamara"
                        />
                    </div>
                </div>
            </template>
        </Dialog>
    </div>
</template>