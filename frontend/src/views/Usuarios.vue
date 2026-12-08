<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import MultiSelect from 'primevue/multiselect'
import Toast from 'primevue/toast'
import DialogHandler from '@/Helpers/DialogHandler'
import UsuarioService from '@/Services/UsuarioService'
import { showConfirmDialog } from '@/Helpers/Dialogs'
import { getFotoPerfilUrl } from '@/Helpers/fotoPerfil'
import { useUserStore } from '@/stores/UserStore'

const STORAGE_KEY = 'usuarios_pendientes_sync_v1'

const dialogHandler = new DialogHandler()
const userStore = useUserStore()

const usuariosServidor = ref([])
const pendientesSync = ref([])
const loading = ref(false)
const syncing = ref(false)
const dialogVisible = ref(false)
const saving = ref(false)
const fileInput = ref(null)
const cameraInput = ref(null)
const fotoPreview = ref(null)
const nombreOriginalEditando = ref('')

// Estado de cámara en vivo
const camaraDialogVisible = ref(false)
const videoRef = ref(null)
const canvasRef = ref(null)
const mediaStream = ref(null)
const camarasDisponibles = ref([])
const camaraSeleccionadaId = ref('')
const facingModeActual = ref('user')
const camaraError = ref('')

const form = ref({
    usuario_id: null,
    nombre_usuario: '',
    uid: '',
    password: 'passs',
    permisos: [],
    foto_perfil: '',
    fotoArchivo: null,
    fotoBase64: null
})

const permisosDisponibles = ref([
    { label: 'Usuarios', value: 'USUARIOS' },
    { label: 'Productos', value: 'PRODUCTOS' },
    { label: 'Ventas', value: 'VENTAS' },
    { label: 'Almacenes', value: 'ALMACENES' },
    { label: 'Conceptos', value: 'CONCEPTOS' },
    { label: 'Movimientos', value: 'MOVIMIENTOS' },
    { label: 'Cancelar ventas', value: 'CANCELACIONES' },
    { label: 'Reportes', value: 'REPORTES' },
    { label: 'Estaciones', value: 'ESTACIONES' }
])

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

const usuarios = computed(() => {
    const pendientesMap = new Map(
        pendientesSync.value.map((item) => [String(item.tempId), { ...item, _pendiente: true }])
    )

    const lista = usuariosServidor.value.map((u) => {
        const pendienteEdit = pendientesSync.value.find(
            (p) => p.usuario_id && p.usuario_id === u.usuario_id
        )
        if (pendienteEdit) {
            pendientesMap.delete(String(pendienteEdit.tempId))
            return {
                ...u,
                ...pendienteEdit,
                _pendiente: true
            }
        }
        return { ...u, _pendiente: false }
    })

    return [...Array.from(pendientesMap.values()), ...lista]
})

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

const base64ToFile = (dataUrl, filename = 'foto_pendiente.jpg') => {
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
    const uidLimpio = item.uid?.trim() || null
    const archivo =
        item.fotoArchivo ||
        (item.fotoBase64 ? base64ToFile(item.fotoBase64, item.fotoNombre || 'foto.jpg') : null)

    if (archivo) {
        const fd = new FormData()
        if (item.usuario_id) fd.append('usuario_id', item.usuario_id)
        fd.append('nombre_usuario', item.nombre_usuario)
        if (uidLimpio) fd.append('uid', uidLimpio)
        fd.append('password', item.password || 'passs')
        fd.append('permisos', JSON.stringify(item.permisos ?? []))
        fd.append('foto_perfil', archivo)
        return fd
    }

    return {
        usuario_id: item.usuario_id,
        nombre_usuario: item.nombre_usuario,
        uid: uidLimpio,
        password: item.password || 'passs',
        permisos: item.permisos ?? []
    }
}

const encolarPendiente = (data, tempIdExistente = null) => {
    const tempId = tempIdExistente || `temp_${Date.now()}_${Math.random().toString(36).slice(2, 7)}`
    const registro = {
        tempId,
        usuario_id: data.usuario_id ?? null,
        nombre_usuario: data.nombre_usuario,
        uid: data.uid?.trim() || null,
        password: data.password || 'passs',
        permisos: [...(data.permisos ?? [])],
        foto_perfil: data.foto_perfil || '',
        fotoBase64: data.fotoBase64 || null,
        fotoNombre: data.fotoArchivo?.name || data.fotoNombre || null
    }

    const idx = pendientesSync.value.findIndex(
        (p) =>
            p.tempId === tempId ||
            (registro.usuario_id && p.usuario_id === registro.usuario_id)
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
            await UsuarioService.post_or_put(construirPayload(item))
            huboCambios = true
        } catch (e) {
            if (esErrorDeRed(e)) {
                restantes.push(item)
            } else {
                restantes.push(item)
            }
        }
    }

    pendientesSync.value = restantes
    guardarPendientesStorage()
    syncing.value = false

    if (huboCambios) {
        dialogHandler.showSuccess('Usuarios pendientes sincronizados con el servidor')
        await loadUsuarios()
    }
}

const loadUsuarios = async () => {
    loading.value = true
    try {
        const response = await UsuarioService.get()
        usuariosServidor.value = response.data.dataset ?? []
    } catch (e) {
        if (!esErrorDeRed(e)) {
            dialogHandler.handleError(e)
        }
    } finally {
        loading.value = false
    }
}

const nuevoUsuario = () => {
    limpiarPreview()
    nombreOriginalEditando.value = ''
    form.value = {
        usuario_id: null,
        nombre_usuario: '',
        uid: '',
        password: 'passs',
        permisos: [],
        foto_perfil: '',
        fotoArchivo: null,
        fotoBase64: null
    }
    dialogVisible.value = true
}

const editarUsuario = (user) => {
    limpiarPreview()
    nombreOriginalEditando.value = user.nombre_usuario
    form.value = {
        usuario_id: user.usuario_id ?? null,
        nombre_usuario: user.nombre_usuario,
        uid: user.uid || '',
        password: 'passs',
        permisos: user.permisos ?? [],
        foto_perfil: user.foto_perfil || '',
        fotoArchivo: null,
        fotoBase64: user.fotoBase64 || null
    }
    fotoPreview.value = user.fotoBase64 || getFotoPerfilUrl(user.foto_perfil)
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
        camaraError.value = 'La cámara en vivo no está disponible en este contexto. Usa la captura nativa.'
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
        facingModeActual.value = facingModeActual.value === 'user' ? 'environment' : 'user'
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

    const archivo = new File([blob], `camara_${Date.now()}.jpg`, { type: 'image/jpeg' })
    await aplicarArchivoFoto(archivo)
    cerrarCamaraDialog()
}

const guardarUsuario = async () => {
    if (!form.value.nombre_usuario) {
        dialogHandler.showError('El nombre de usuario es obligatorio')
        return
    }

    saving.value = true
    const uidLimpio = form.value.uid?.trim() || null

    try {
        if (!navigator.onLine) {
            encolarPendiente({ ...form.value, uid: uidLimpio })
            dialogHandler.showSuccess('Sin conexión: usuario guardado localmente hasta sincronizar')
            dialogVisible.value = false
            limpiarPreview()
            return
        }

        const response = await UsuarioService.post_or_put(construirPayload(form.value))
        const fotoGuardada = response?.data?.dataset?.foto_perfil ?? form.value.foto_perfil

        pendientesSync.value = pendientesSync.value.filter(
            (p) =>
                !(form.value.usuario_id && p.usuario_id === form.value.usuario_id) &&
                p.nombre_usuario !== nombreOriginalEditando.value
        )
        guardarPendientesStorage()

        const esUsuarioActual =
            Boolean(form.value.usuario_id) &&
            (userStore.user?.usuario_id === form.value.usuario_id ||
                userStore.user?.nombre_usuario === nombreOriginalEditando.value)

        if (esUsuarioActual) {
            userStore.editUserData({
                nombre_usuario: form.value.nombre_usuario,
                uid: uidLimpio,
                foto_perfil: fotoGuardada || ''
            })
        }

        dialogHandler.showSuccess('Usuario guardado correctamente')
        dialogVisible.value = false
        limpiarPreview()
        await loadUsuarios()
    } catch (e) {
        if (esErrorDeRed(e)) {
            encolarPendiente({ ...form.value, uid: uidLimpio })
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

const eliminarUsuario = async (user) => {
    const confirm = await showConfirmDialog('Eliminar usuario', '¿Estás seguro?')
    if (!confirm) return

    if (user._pendiente && !user.usuario_id) {
        pendientesSync.value = pendientesSync.value.filter((p) => p.tempId !== user.tempId)
        guardarPendientesStorage()
        dialogHandler.showSuccess('Usuario pendiente eliminado de local')
        return
    }

    try {
        await UsuarioService.delete({ usuario_id: user.usuario_id })
        dialogHandler.showSuccess('Usuario eliminado')
        await loadUsuarios()
    } catch (e) {
        dialogHandler.handleError(e)
    }
}

onMounted(() => {
    cargarPendientesStorage()
    loadUsuarios()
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
                            Usuarios
                        </h1>
                        <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                            {{ usuarios.length }} registrados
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
                        Gestión de accesos RFID y permisos del sistema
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
                    <Button label="Nuevo usuario" icon="pi pi-user-plus"
                        class="bg-emerald-600 hover:bg-emerald-500 border-none text-white shadow-lg shadow-emerald-950/50"
                        @click="nuevoUsuario" />
                </div>
            </div>

            <div class="rounded-2xl border border-slate-800/80 bg-[#111827] shadow-lg shadow-black/20 overflow-hidden">
                <DataTable :value="usuarios" :loading="loading" responsiveLayout="scroll">
                    <template #empty>
                        <div class="py-12 text-center text-slate-500 text-sm">
                            <i class="pi pi-users text-2xl mb-2 block text-slate-600"></i>
                            No hay usuarios registrados
                        </div>
                    </template>

                    <Column field="nombre_usuario" header="Usuario">
                        <template #body="{ data }">
                            <div class="flex items-center gap-3">
                                <div class="h-9 w-9 rounded-xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400 font-bold text-sm shrink-0 overflow-hidden">
                                    <img
                                        v-if="data.fotoBase64 || getFotoPerfilUrl(data.foto_perfil)"
                                        :src="data.fotoBase64 || getFotoPerfilUrl(data.foto_perfil)"
                                        :alt="data.nombre_usuario"
                                        class="h-full w-full object-cover"
                                    />
                                    <span v-else>
                                        {{ data.nombre_usuario.charAt(0).toUpperCase() }}
                                    </span>
                                </div>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-medium text-slate-200">
                                        {{ data.nombre_usuario }}
                                    </span>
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

                    <Column field="uid" header="RFID UID">
                        <template #body="{ data }">
                            <span v-if="data.uid" class="inline-flex items-center gap-1.5 text-xs font-mono text-slate-300 bg-[#090D16] border border-slate-800 px-2.5 py-1 rounded-md">
                                <i class="pi pi-id-card text-[11px] text-emerald-400"></i>
                                {{ data.uid }}
                            </span>
                            <span v-else class="text-xs text-slate-500 italic">
                                Sin asignar
                            </span>
                        </template>
                    </Column>

                    <Column field="permisos" header="Permisos">
                        <template #body="{ data }">
                            <div v-if="data.permisos?.length" class="flex flex-wrap gap-1.5">
                                <span v-for="permiso in data.permisos" :key="permiso"
                                    class="text-[11px] font-semibold px-2 py-0.5 rounded-md bg-slate-800/80 text-slate-300 border border-slate-700/60">
                                    {{ permiso }}
                                </span>
                            </div>
                            <span v-else class="text-xs text-slate-500 italic">
                                Sin permisos
                            </span>
                        </template>
                    </Column>

                    <Column header="Acciones" style="width: 120px">
                        <template #body="{ data }">
                            <div class="flex gap-1">
                                <Button icon="pi pi-pencil" rounded text severity="secondary" @click="editarUsuario(data)" />
                                <Button icon="pi pi-trash" rounded text severity="danger" @click="eliminarUsuario(data)" />
                            </div>
                        </template>
                    </Column>
                </DataTable>
            </div>
        </div>

        <Dialog v-model:visible="dialogVisible" modal :closable="false" :style="{ width: '90vw', maxWidth: '440px' }">
            <template #header>
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 flex items-center justify-center">
                        <i class="pi pi-id-card text-lg" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-white">
                            {{ form.usuario_id ? 'Editar usuario' : 'Nuevo usuario' }}
                        </h2>
                        <p class="text-xs text-slate-400">
                            Información básica, foto, tarjeta RFID y permisos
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
                            {{ form.nombre_usuario?.charAt(0).toUpperCase() || 'U' }}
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
                        Usuario
                    </label>
                    <InputText v-model="form.nombre_usuario" class="w-full" placeholder="Nombre de usuario" />
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        UID (Tarjeta RFID)
                    </label>
                    <InputText v-model="form.uid" class="w-full font-mono uppercase" placeholder="Ej. A1B2C3D4" maxlength="100" />
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        Permisos
                    </label>
                    <MultiSelect v-model="form.permisos" :options="permisosDisponibles" optionLabel="label"
                        optionValue="value" display="chip" class="w-full" placeholder="Selecciona permisos" />
                </div>
            </div>

            <template #footer>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800 mt-2">
                    <Button label="Cancelar" text severity="secondary" @click="dialogVisible = false" />
                    <Button label="Guardar" icon="pi pi-check" :loading="saving"
                        class="bg-emerald-600 hover:bg-emerald-500 border-none text-white" @click="guardarUsuario" />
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
                        <h3 class="text-base font-bold text-white">Capturar foto con cámara</h3>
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