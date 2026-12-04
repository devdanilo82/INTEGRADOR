<script setup>
import { ref, onMounted } from 'vue'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import Checkbox from 'primevue/checkbox'
import Toast from 'primevue/toast'
import DialogHandler from '@/Helpers/DialogHandler'
import ConceptoService from '@/Services/ConceptoService'
import { showConfirmDialog } from '@/Helpers/Dialogs'

const dialogHandler = new DialogHandler()

const conceptos = ref([])
const loading = ref(false)
const dialogVisible = ref(false)
const saving = ref(false)

const form = ref({
    concepto_id: null,
    nombre: '',
    tipo: 'ENTRADA',
    es_traspaso: false
})

const loadConceptos = async () => {
    loading.value = true
    try {
        const response = await ConceptoService.get()
        conceptos.value = response.data.dataset
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        loading.value = false
    }
}

const nuevoConcepto = () => {
    form.value = {
        concepto_id: null,
        nombre: '',
        tipo: 'ENTRADA',
        es_traspaso: false
    }
    dialogVisible.value = true
}

const editarConcepto = (concepto) => {
    form.value = {
        concepto_id: concepto.concepto_id,
        nombre: concepto.nombre,
        tipo: concepto.tipo,
        es_traspaso: Boolean(concepto.es_traspaso)
    }
    dialogVisible.value = true
}

const guardarConcepto = async () => {
    if (!form.value.nombre?.trim() || !form.value.tipo) {
        dialogHandler.showError('Nombre y tipo son obligatorios')
        return
    }

    saving.value = true
    try {
        const payload = {
            ...form.value,
            nombre: form.value.nombre.trim(),
            es_traspaso: Boolean(form.value.es_traspaso)
        }
        await ConceptoService.post_or_put(payload)
        dialogHandler.showSuccess('Concepto guardado correctamente')
        dialogVisible.value = false
        loadConceptos()
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        saving.value = false
    }
}

const eliminarConcepto = async (concepto) => {
    const confirm = await showConfirmDialog('Eliminar concepto', '¿Estás seguro?')
    if (!confirm) return

    try {
        await ConceptoService.delete({ concepto_id: concepto.concepto_id })
        dialogHandler.showSuccess('Concepto eliminado')
        loadConceptos()
    } catch (e) {
        dialogHandler.handleError(e)
    }
}

onMounted(loadConceptos)
</script>

<template>
    <div>
        <Toast />

        <div class="space-y-6">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <div>
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl font-bold text-white tracking-tight">
                            Conceptos de Movimiento
                        </h1>
                        <span
                            class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                            {{ conceptos.length }} registrados
                        </span>
                    </div>
                    <p class="text-sm text-slate-400 mt-1">
                        Catálogo de entradas, salidas y traspasos de inventario
                    </p>
                </div>

                <Button label="Nuevo concepto" icon="pi pi-plus"
                    class="bg-emerald-600 hover:bg-emerald-500 border-none text-white shadow-lg shadow-emerald-950/50"
                    @click="nuevoConcepto" />
            </div>

            <div class="rounded-2xl border border-slate-800/80 bg-[#111827] shadow-lg shadow-black/20 overflow-hidden">
                <DataTable :value="conceptos" :loading="loading" responsiveLayout="scroll" paginator :rows="10"
                    :rowsPerPageOptions="[5, 10, 20, 50]">
                    <template #empty>
                        <div class="py-12 text-center text-slate-500 text-sm">
                            <i class="pi pi-tags text-2xl mb-2 block text-slate-600"></i>
                            No hay conceptos registrados
                        </div>
                    </template>

                    <Column field="nombre" header="Concepto">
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

                    <Column field="tipo" header="Tipo">
                        <template #body="{ data }">
                            <span :class="[
                                'text-xs font-semibold px-2.5 py-1 rounded-full border',
                                data.tipo === 'ENTRADA'
                                    ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20'
                                    : 'bg-rose-500/10 text-rose-400 border-rose-500/20'
                            ]">
                                {{ data.tipo }}
                            </span>
                        </template>
                    </Column>

                    <Column field="es_traspaso" header="Traspaso">
                        <template #body="{ data }">
                            <span v-if="Boolean(data.es_traspaso)"
                                class="text-xs font-semibold px-2.5 py-1 rounded-full bg-sky-500/10 text-sky-400 border border-sky-500/20">
                                Sí
                            </span>
                            <span v-else
                                class="text-xs font-semibold px-2.5 py-1 rounded-full bg-slate-800/80 text-slate-400 border border-slate-700/60">
                                No
                            </span>
                        </template>
                    </Column>

                    <Column header="Acciones" style="width: 120px">
                        <template #body="{ data }">
                            <div class="flex gap-1">
                                <Button icon="pi pi-pencil" rounded text severity="secondary"
                                    @click="editarConcepto(data)" />
                                <Button icon="pi pi-trash" rounded text severity="danger"
                                    @click="eliminarConcepto(data)" />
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
                        <i class="pi pi-tags text-lg" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-white">
                            {{ form.concepto_id ? 'Editar concepto' : 'Nuevo concepto' }}
                        </h2>
                        <p class="text-xs text-slate-400">
                            Tipo de movimiento y comportamiento
                        </p>
                    </div>
                </div>
            </template>

            <div class="space-y-4 pt-2">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        Nombre del concepto
                    </label>
                    <InputText v-model="form.nombre" class="w-full" placeholder="Ej. Compra a proveedor" maxlength="100" />
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        Tipo de movimiento
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <button type="button" @click="form.tipo = 'ENTRADA'" :class="[
                            'px-3 py-2.5 rounded-xl border text-xs font-semibold transition-all flex items-center justify-center gap-2',
                            form.tipo === 'ENTRADA'
                                ? 'bg-emerald-500/15 border-emerald-500/40 text-emerald-400'
                                : 'bg-[#090D16] border-slate-800 text-slate-400 hover:border-slate-700'
                        ]">
                            <i class="pi pi-arrow-down-left text-xs" />
                            ENTRADA
                        </button>
                        <button type="button" @click="form.tipo = 'SALIDA'" :class="[
                            'px-3 py-2.5 rounded-xl border text-xs font-semibold transition-all flex items-center justify-center gap-2',
                            form.tipo === 'SALIDA'
                                ? 'bg-rose-500/15 border-rose-500/40 text-rose-400'
                                : 'bg-[#090D16] border-slate-800 text-slate-400 hover:border-slate-700'
                        ]">
                            <i class="pi pi-arrow-up-right text-xs" />
                            SALIDA
                        </button>
                    </div>
                </div>

                <div class="flex items-center gap-3 p-3 rounded-xl bg-[#090D16] border border-slate-800">
                    <Checkbox v-model="form.es_traspaso" :binary="true" inputId="es_traspaso" />
                    <label for="es_traspaso" class="cursor-pointer select-none">
                        <span class="block text-sm font-medium text-slate-200">Es traspaso entre almacenes</span>
                        <span class="block text-xs text-slate-400">Genera movimiento en almacén origen y destino</span>
                    </label>
                </div>
            </div>

            <template #footer>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800 mt-2">
                    <Button label="Cancelar" text severity="secondary" @click="dialogVisible = false" />
                    <Button label="Guardar" icon="pi pi-check" :loading="saving"
                        class="bg-emerald-600 hover:bg-emerald-500 border-none text-white" @click="guardarConcepto" />
                </div>
            </template>
        </Dialog>
    </div>
</template>