<script setup>
import { ref, onMounted } from 'vue'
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

const dialogHandler = new DialogHandler()
const userStore = useUserStore()

const usuarios = ref([])
const loading = ref(false)
const dialogVisible = ref(false)
const saving = ref(false)
const fileInput = ref(null)
const fotoPreview = ref(null)
const nombreOriginalEditando = ref('')

const form = ref({
    usuario_id: null,
    nombre_usuario: '',
    uid: '',
    password: 'passs',
    permisos: [],
    foto_perfil: '',
    fotoArchivo: null
})

const permisosDisponibles = ref([
    { label: 'Usuarios', value: 'USUARIOS' },
    { label: 'Productos', value: 'PRODUCTOS' },
    { label: 'Ventas', value: 'VENTAS' },
    { label: 'Almacenes', value: 'ALMACENES' },
    { label: 'Conceptos', value: 'CONCEPTOS' },
    { label: 'Movimientos', value: 'MOVIMIENTOS' }
])

const limpiarPreview = () => {
    if (fotoPreview.value && fotoPreview.value.startsWith('blob:')) {
        URL.revokeObjectURL(fotoPreview.value)
    }
    fotoPreview.value = null
}

const loadUsuarios = async () => {
    loading.value = true
    try {
        const response = await UsuarioService.get()
        usuarios.value = response.data.dataset
    } catch (e) {
        dialogHandler.handleError(e)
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
        fotoArchivo: null
    }
    dialogVisible.value = true
}

const editarUsuario = (user) => {
    limpiarPreview()
    nombreOriginalEditando.value = user.nombre_usuario
    form.value = {
        usuario_id: user.usuario_id,
        nombre_usuario: user.nombre_usuario,
        uid: user.uid || '',
        password: 'passs',
        permisos: user.permisos ?? [],
        foto_perfil: user.foto_perfil || '',
        fotoArchivo: null
    }
    fotoPreview.value = getFotoPerfilUrl(user.foto_perfil)
    dialogVisible.value = true
}

const seleccionarFoto = () => {
    fileInput.value?.click()
}

const onFotoChange = (event) => {
    const file = event.target.files?.[0]
    if (!file) return

    if (!file.type.startsWith('image/')) {
        dialogHandler.showError('Selecciona una imagen válida (JPG, PNG o WEBP)')
        return
    }

    limpiarPreview()
    form.value.fotoArchivo = file
    fotoPreview.value = URL.createObjectURL(file)
}

const guardarUsuario = async () => {
    if (!form.value.nombre_usuario) {
        dialogHandler.showError('El nombre de usuario es obligatorio')
        return
    }

    saving.value = true
    try {
        const uidLimpio = form.value.uid?.trim() || null
        let payload

        if (form.value.fotoArchivo) {
            const fd = new FormData()
            if (form.value.usuario_id) fd.append('usuario_id', form.value.usuario_id)
            fd.append('nombre_usuario', form.value.nombre_usuario)
            if (uidLimpio) fd.append('uid', uidLimpio)
            fd.append('password', 'passs')
            fd.append('permisos', JSON.stringify(form.value.permisos ?? []))
            fd.append('foto_perfil', form.value.fotoArchivo)
            payload = fd
        } else {
            payload = {
                usuario_id: form.value.usuario_id,
                nombre_usuario: form.value.nombre_usuario,
                uid: uidLimpio,
                password: 'passs',
                permisos: form.value.permisos ?? []
            }
        }

        const response = await UsuarioService.post_or_put(payload)
        const fotoGuardada = response?.data?.dataset?.foto_perfil ?? form.value.foto_perfil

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
        loadUsuarios()
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        saving.value = false
    }
}

const eliminarUsuario = async (user) => {
    const confirm = await showConfirmDialog('Eliminar usuario', '¿Estás seguro?')
    if (!confirm) return

    try {
        await UsuarioService.delete({ usuario_id: user.usuario_id })
        dialogHandler.showSuccess('Usuario eliminado')
        loadUsuarios()
    } catch (e) {
        dialogHandler.handleError(e)
    }
}

onMounted(loadUsuarios)
</script>

<template>
    <div>
        <Toast />

        <div class="space-y-6">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <div>
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl font-bold text-white tracking-tight">
                            Usuarios
                        </h1>
                        <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                            {{ usuarios.length }} registrados
                        </span>
                    </div>
                    <p class="text-sm text-slate-400 mt-1">
                        Gestión de accesos RFID y permisos del sistema
                    </p>
                </div>

                <Button label="Nuevo usuario" icon="pi pi-user-plus"
                    class="bg-emerald-600 hover:bg-emerald-500 border-none text-white shadow-lg shadow-emerald-950/50"
                    @click="nuevoUsuario" />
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
                                        v-if="getFotoPerfilUrl(data.foto_perfil)"
                                        :src="getFotoPerfilUrl(data.foto_perfil)"
                                        :alt="data.nombre_usuario"
                                        class="h-full w-full object-cover"
                                    />
                                    <span v-else>
                                        {{ data.nombre_usuario.charAt(0).toUpperCase() }}
                                    </span>
                                </div>
                                <span class="font-medium text-slate-200">
                                    {{ data.nombre_usuario }}
                                </span>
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
                        <Button
                            type="button"
                            label="Elegir foto"
                            icon="pi pi-camera"
                            size="small"
                            outlined
                            severity="secondary"
                            @click="seleccionarFoto"
                        />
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
    </div>
</template>