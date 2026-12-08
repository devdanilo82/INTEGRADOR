<script setup>
import { ref, onMounted } from 'vue'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import Toast from 'primevue/toast'
import DialogHandler from '@/Helpers/DialogHandler'
import EstacionService from '@/Services/EstacionService'
import { showConfirmDialog } from '@/Helpers/Dialogs'

const dialogHandler = new DialogHandler()

const estaciones = ref([])
const loading = ref(false)
const dialogVisible = ref(false)
const saving = ref(false)
const form = ref({ estacion_id: null, nombre: '', activo: true })
const hashVisible = ref({})

const loadEstaciones = async () => {
    loading.value = true
    try {
        const response = await EstacionService.listar()
        estaciones.value = response.data.dataset
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        loading.value = false
    }
}

const nuevaEstacion = () => {
    form.value = { estacion_id: null, nombre: '', activo: true }
    dialogVisible.value = true
}

const editarEstacion = (est) => {
    form.value = { estacion_id: est.estacion_id, nombre: est.nombre, activo: Boolean(est.activo) }
    dialogVisible.value = true
}

const guardar = async (payload, mensaje) => {
    saving.value = true
    try {
        const res = await EstacionService.post_or_put(payload)
        dialogHandler.showSuccess(mensaje)
        dialogVisible.value = false
        await loadEstaciones()
        return res.data.dataset
    } catch (e) {
        dialogHandler.handleError(e)
        return null
    } finally {
        saving.value = false
    }
}

const guardarEstacion = async () => {
    if (!form.value.nombre?.trim()) {
        dialogHandler.showError('El nombre de la estación es obligatorio')
        return
    }
    const esNueva = !form.value.estacion_id
    const est = await guardar({ ...form.value, nombre: form.value.nombre.trim() }, 'Estación guardada correctamente')
    if (est && esNueva) {
        hashVisible.value = { ...hashVisible.value, [est.estacion_id]: true }
    }
}

const alternarActivo = async (est) => {
    const activar = !est.activo
    if (!activar) {
        const ok = await showConfirmDialog('Desactivar estación', `El lector de "${est.nombre}" dejará de poder iniciar sesión. ¿Continuar?`)
        if (!ok) return
    }
    await guardar({ estacion_id: est.estacion_id, nombre: est.nombre, activo: activar },
        activar ? 'Estación activada' : 'Estación desactivada')
}

const regenerarHash = async (est) => {
    const ok = await showConfirmDialog('Generar nuevo hash',
        `Tendrás que configurar el nuevo hash en el ESP32 de "${est.nombre}"; el actual dejará de funcionar. ¿Continuar?`)
    if (!ok) return
    const res = await guardar({ estacion_id: est.estacion_id, nombre: est.nombre, activo: Boolean(est.activo), regenerar_hash: true },
        'Nuevo hash generado')
    if (res) hashVisible.value = { ...hashVisible.value, [est.estacion_id]: true }
}

const eliminarEstacion = async (est) => {
    const ok = await showConfirmDialog('Eliminar estación', `Se eliminará "${est.nombre}" y su lector dejará de funcionar. ¿Continuar?`)
    if (!ok) return

    try {
        await EstacionService.delete({ estacion_id: est.estacion_id })
        dialogHandler.showSuccess('Estación eliminada')
        loadEstaciones()
    } catch (e) {
        dialogHandler.handleError(e)
    }
}

const copiarHash = async (hash) => {
    try {
        await navigator.clipboard.writeText(hash)
        dialogHandler.showSuccess('Hash copiado al portapapeles')
    } catch {
        dialogHandler.showError('No se pudo copiar; selecciónalo manualmente')
    }
}

const ocultar = (hash) => `${hash.slice(0, 6)}••••••••${hash.slice(-4)}`

onMounted(loadEstaciones)
</script>

<template>
    <div>
        <Toast />

        <div class="space-y-6">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <div>
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl font-bold text-white tracking-tight">Estaciones</h1>
                        <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                            {{ estaciones.filter(e => e.activo).length }} activas de {{ estaciones.length }}
                        </span>
                    </div>
                    <p class="text-sm text-slate-400 mt-1">
                        Cajas con lector RFID (ESP32). Cada estación se identifica con su hash.
                    </p>
                </div>

                <Button label="Nueva estación" icon="pi pi-plus"
                    class="bg-emerald-600 hover:bg-emerald-500 border-none text-white shadow-lg shadow-emerald-950/50"
                    @click="nuevaEstacion" />
            </div>

            <div class="rounded-2xl border border-slate-800/80 bg-[#111827] shadow-lg shadow-black/20 overflow-hidden">
                <DataTable :value="estaciones" :loading="loading" responsiveLayout="scroll">
                    <template #empty>
                        <div class="py-12 text-center text-slate-500 text-sm">
                            <i class="pi pi-wifi text-2xl mb-2 block text-slate-600"></i>
                            No hay estaciones registradas
                        </div>
                    </template>

                    <Column field="nombre" header="Estación">
                        <template #body="{ data }">
                            <div class="flex items-center gap-3">
                                <div :class="[
                                    'h-9 w-9 rounded-xl border flex items-center justify-center shrink-0',
                                    data.activo ? 'bg-emerald-500/10 border-emerald-500/20 text-emerald-400' : 'bg-slate-800 border-slate-700 text-slate-500'
                                ]">
                                    <i class="pi pi-wifi text-sm"></i>
                                </div>
                                <span class="font-medium text-slate-200">{{ data.nombre }}</span>
                            </div>
                        </template>
                    </Column>

                    <Column header="Hash para el ESP32">
                        <template #body="{ data }">
                            <div class="flex items-center gap-1">
                                <code class="text-[11px] font-mono text-slate-300 bg-[#090D16] border border-slate-800 px-2 py-1 rounded-md break-all max-w-[340px]">
                                    {{ hashVisible[data.estacion_id] ? data.estacion_hash : ocultar(data.estacion_hash) }}
                                </code>
                                <Button :icon="hashVisible[data.estacion_id] ? 'pi pi-eye-slash' : 'pi pi-eye'" rounded text
                                    severity="secondary" size="small" title="Mostrar / ocultar"
                                    @click="hashVisible = { ...hashVisible, [data.estacion_id]: !hashVisible[data.estacion_id] }" />
                                <Button icon="pi pi-copy" rounded text severity="secondary" size="small" title="Copiar"
                                    @click="copiarHash(data.estacion_hash)" />
                            </div>
                        </template>
                    </Column>

                    <Column field="activo" header="Estado">
                        <template #body="{ data }">
                            <button type="button" @click="alternarActivo(data)" :class="[
                                'text-xs font-semibold px-2.5 py-1 rounded-full border cursor-pointer',
                                data.activo
                                    ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20'
                                    : 'bg-slate-800 text-slate-400 border-slate-700'
                            ]" :title="data.activo ? 'Clic para desactivar' : 'Clic para activar'">
                                {{ data.activo ? 'Activa' : 'Inactiva' }}
                            </button>
                        </template>
                    </Column>

                    <Column header="Acciones" style="width: 160px">
                        <template #body="{ data }">
                            <div class="flex gap-1">
                                <Button icon="pi pi-pencil" rounded text severity="secondary" title="Renombrar"
                                    @click="editarEstacion(data)" />
                                <Button icon="pi pi-refresh" rounded text severity="warn" title="Generar nuevo hash"
                                    @click="regenerarHash(data)" />
                                <Button icon="pi pi-trash" rounded text severity="danger" title="Eliminar"
                                    @click="eliminarEstacion(data)" />
                            </div>
                        </template>
                    </Column>
                </DataTable>
            </div>
        </div>

        <Dialog v-model:visible="dialogVisible" modal :closable="false" :style="{ width: '90vw', maxWidth: '420px' }">
            <template #header>
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 flex items-center justify-center">
                        <i class="pi pi-wifi text-lg" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-white">
                            {{ form.estacion_id ? 'Editar estación' : 'Nueva estación' }}
                        </h2>
                        <p v-if="!form.estacion_id" class="text-xs text-slate-400">
                            El hash se genera automáticamente al guardar
                        </p>
                    </div>
                </div>
            </template>

            <div class="space-y-4 pt-2">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Nombre</label>
                    <InputText v-model="form.nombre" class="w-full" placeholder="Ej. Caja 2" maxlength="100"
                        @keyup.enter="guardarEstacion" />
                </div>
                <label class="flex items-center gap-3 p-3 rounded-xl bg-[#090D16] border border-slate-800 cursor-pointer">
                    <input v-model="form.activo" type="checkbox" class="h-4 w-4 rounded accent-emerald-500 cursor-pointer" />
                    <span class="text-sm text-slate-200">Estación activa</span>
                </label>
            </div>

            <template #footer>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800 mt-2">
                    <Button label="Cancelar" text severity="secondary" @click="dialogVisible = false" />
                    <Button label="Guardar" icon="pi pi-check" :loading="saving"
                        class="bg-emerald-600 hover:bg-emerald-500 border-none text-white" @click="guardarEstacion" />
                </div>
            </template>
        </Dialog>
    </div>
</template>
