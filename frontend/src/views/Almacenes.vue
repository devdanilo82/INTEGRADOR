<script setup>
import { ref, onMounted } from 'vue'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import Toast from 'primevue/toast'
import DialogHandler from '@/Helpers/DialogHandler'
import AlmacenService from '@/Services/AlmacenService'
import { showConfirmDialog } from '@/Helpers/Dialogs'

const dialogHandler = new DialogHandler()

const almacenes = ref([])
const loading = ref(false)
const dialogVisible = ref(false)
const saving = ref(false)

const form = ref({
    almacen_id: null,
    nombre: '',
    ubicacion: '',
    es_venta: false
})

const loadAlmacenes = async () => {
    loading.value = true
    try {
        const response = await AlmacenService.get()
        almacenes.value = response.data.dataset
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        loading.value = false
    }
}

const nuevoAlmacen = () => {
    form.value = {
        almacen_id: null,
        nombre: '',
        ubicacion: '',
        es_venta: false
    }
    dialogVisible.value = true
}

const editarAlmacen = (almacen) => {
    form.value = {
        almacen_id: almacen.almacen_id,
        nombre: almacen.nombre,
        ubicacion: almacen.ubicacion || '',
        es_venta: Boolean(almacen.es_venta)
    }
    dialogVisible.value = true
}

const guardarAlmacen = async () => {
    if (!form.value.nombre?.trim()) {
        dialogHandler.showError('El nombre del almacén es obligatorio')
        return
    }

    saving.value = true
    try {
        const payload = {
            ...form.value,
            nombre: form.value.nombre.trim(),
            ubicacion: form.value.ubicacion?.trim() || null,
            es_venta: Boolean(form.value.es_venta)
        }
        await AlmacenService.post_or_put(payload)
        dialogHandler.showSuccess('Almacén guardado correctamente')
        dialogVisible.value = false
        loadAlmacenes()
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        saving.value = false
    }
}

const eliminarAlmacen = async (almacen) => {
    const confirm = await showConfirmDialog('Eliminar almacén', '¿Estás seguro?')
    if (!confirm) return

    try {
        await AlmacenService.delete({ almacen_id: almacen.almacen_id })
        dialogHandler.showSuccess('Almacén eliminado')
        loadAlmacenes()
    } catch (e) {
        dialogHandler.handleError(e)
    }
}

onMounted(loadAlmacenes)
</script>

<template>
    <div>
        <Toast />

        <div class="space-y-6">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <div>
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl font-bold text-white tracking-tight">
                            Almacenes
                        </h1>
                        <span
                            class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                            {{ almacenes.length }} registrados
                        </span>
                    </div>
                    <p class="text-sm text-slate-400 mt-1">
                        Gestión de almacenes, ubicaciones y almacén asignado a punto de venta
                    </p>
                </div>

                <Button label="Nuevo almacén" icon="pi pi-plus"
                    class="bg-emerald-600 hover:bg-emerald-500 border-none text-white shadow-lg shadow-emerald-950/50"
                    @click="nuevoAlmacen" />
            </div>

            <div class="rounded-2xl border border-slate-800/80 bg-[#111827] shadow-lg shadow-black/20 overflow-hidden">
                <DataTable :value="almacenes" :loading="loading" responsiveLayout="scroll" paginator :rows="10"
                    :rowsPerPageOptions="[5, 10, 20, 50]">
                    <template #empty>
                        <div class="py-12 text-center text-slate-500 text-sm">
                            <i class="pi pi-building text-2xl mb-2 block text-slate-600"></i>
                            No hay almacenes registrados
                        </div>
                    </template>

                    <Column field="nombre" header="Almacén">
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

                    <Column field="ubicacion" header="Ubicación">
                        <template #body="{ data }">
                            <span v-if="data.ubicacion" class="text-sm text-slate-300">
                                {{ data.ubicacion }}
                            </span>
                            <span v-else class="text-xs text-slate-500 italic">
                                Sin ubicación
                            </span>
                        </template>
                    </Column>

                    <Column field="es_venta" header="Punto de Venta">
                        <template #body="{ data }">
                            <span v-if="data.es_venta"
                                class="inline-flex items-center gap-1.5 text-xs font-semibold px-2.5 py-1 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                                <i class="pi pi-shopping-bag text-[10px]" />
                                Almacén de ventas
                            </span>
                            <span v-else class="text-xs text-slate-500">
                                —
                            </span>
                        </template>
                    </Column>

                    <Column header="Acciones" style="width: 120px">
                        <template #body="{ data }">
                            <div class="flex gap-1">
                                <Button icon="pi pi-pencil" rounded text severity="secondary"
                                    @click="editarAlmacen(data)" />
                                <Button icon="pi pi-trash" rounded text severity="danger"
                                    @click="eliminarAlmacen(data)" />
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
                        <i class="pi pi-building text-lg" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-white">
                            {{ form.almacen_id ? 'Editar almacén' : 'Nuevo almacén' }}
                        </h2>
                        <p class="text-xs text-slate-400">
                            Nombre, ubicación física y rol en caja
                        </p>
                    </div>
                </div>
            </template>

            <div class="space-y-4 pt-2">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        Nombre del almacén
                    </label>
                    <InputText v-model="form.nombre" class="w-full" placeholder="Ej. Almacén General" maxlength="100" />
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        Ubicación <span class="text-slate-500 normal-case font-normal">(opcional)</span>
                    </label>
                    <InputText v-model="form.ubicacion" class="w-full" placeholder="Ej. Planta baja, pasillo B"
                        maxlength="200" />
                </div>

                <label
                    class="flex items-start gap-3 p-3 rounded-xl bg-[#090D16] border border-slate-800 cursor-pointer hover:border-slate-700 transition-colors">
                    <input v-model="form.es_venta" type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded accent-emerald-500 cursor-pointer" />
                    <div class="space-y-0.5">
                        <span class="block text-sm font-medium text-slate-200">
                            Usar como almacén de ventas (POS)
                        </span>
                        <span class="block text-xs text-slate-400">
                            Solo puede haber uno activo; si eliges este, se desmarcará cualquier otro.
                        </span>
                    </div>
                </label>
            </div>

            <template #footer>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800 mt-2">
                    <Button label="Cancelar" text severity="secondary" @click="dialogVisible = false" />
                    <Button label="Guardar" icon="pi pi-check" :loading="saving"
                        class="bg-emerald-600 hover:bg-emerald-500 border-none text-white" @click="guardarAlmacen" />
                </div>
            </template>
        </Dialog>
    </div>
</template>