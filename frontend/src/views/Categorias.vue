<script setup>
import { ref, onMounted } from 'vue'
import DataTable from 'primevue/datatable'
import Column from 'primevue/column'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import Toast from 'primevue/toast'
import DialogHandler from '@/Helpers/DialogHandler'
import CategoriaService from '@/Services/CategoriaService'
import { showConfirmDialog } from '@/Helpers/Dialogs'

const dialogHandler = new DialogHandler()

const colores = ['#10b981', '#0ea5e9', '#8b5cf6', '#f59e0b', '#f43f5e', '#14b8a6', '#6366f1', '#64748b']

const categorias = ref([])
const loading = ref(false)
const dialogVisible = ref(false)
const saving = ref(false)
const form = ref({ categoria_id: null, nombre: '', color: colores[0] })

const loadCategorias = async () => {
    loading.value = true
    try {
        const response = await CategoriaService.get()
        categorias.value = response.data.dataset
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        loading.value = false
    }
}

const nuevaCategoria = () => {
    form.value = { categoria_id: null, nombre: '', color: colores[categorias.value.length % colores.length] }
    dialogVisible.value = true
}

const editarCategoria = (cat) => {
    form.value = { categoria_id: cat.categoria_id, nombre: cat.nombre, color: cat.color || colores[0] }
    dialogVisible.value = true
}

const guardarCategoria = async () => {
    if (!form.value.nombre?.trim()) {
        dialogHandler.showError('El nombre de la categoría es obligatorio')
        return
    }

    saving.value = true
    try {
        await CategoriaService.post_or_put({ ...form.value, nombre: form.value.nombre.trim() })
        dialogHandler.showSuccess('Categoría guardada correctamente')
        dialogVisible.value = false
        loadCategorias()
    } catch (e) {
        dialogHandler.handleError(e)
    } finally {
        saving.value = false
    }
}

const eliminarCategoria = async (cat) => {
    const texto = Number(cat.productos) > 0
        ? `Sus ${cat.productos} producto(s) quedarán sin categoría. ¿Continuar?`
        : '¿Estás seguro?'
    const confirm = await showConfirmDialog(`Eliminar "${cat.nombre}"`, texto)
    if (!confirm) return

    try {
        await CategoriaService.delete({ categoria_id: cat.categoria_id })
        dialogHandler.showSuccess('Categoría eliminada')
        loadCategorias()
    } catch (e) {
        dialogHandler.handleError(e)
    }
}

onMounted(loadCategorias)
</script>

<template>
    <div>
        <Toast />

        <div class="space-y-6">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <div>
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl font-bold text-white tracking-tight">Categorías</h1>
                        <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                            {{ categorias.length }} registradas
                        </span>
                    </div>
                    <p class="text-sm text-slate-400 mt-1">
                        Agrupa los productos para filtrarlos en el punto de venta y en los reportes
                    </p>
                </div>

                <Button label="Nueva categoría" icon="pi pi-plus"
                    class="bg-emerald-600 hover:bg-emerald-500 border-none text-white shadow-lg shadow-emerald-950/50"
                    @click="nuevaCategoria" />
            </div>

            <div class="rounded-2xl border border-slate-800/80 bg-[#111827] shadow-lg shadow-black/20 overflow-hidden">
                <DataTable :value="categorias" :loading="loading" responsiveLayout="scroll" paginator :rows="10"
                    :rowsPerPageOptions="[5, 10, 20, 50]">
                    <template #empty>
                        <div class="py-12 text-center text-slate-500 text-sm">
                            <i class="pi pi-tags text-2xl mb-2 block text-slate-600"></i>
                            No hay categorías registradas
                        </div>
                    </template>

                    <Column field="nombre" header="Categoría">
                        <template #body="{ data }">
                            <div class="flex items-center gap-3">
                                <span class="h-9 w-9 rounded-xl flex items-center justify-center text-sm font-bold text-white shrink-0"
                                    :style="{ backgroundColor: (data.color || '#64748b') + '33', color: data.color || '#94a3b8' }">
                                    {{ data.nombre.charAt(0).toUpperCase() }}
                                </span>
                                <span class="font-medium text-slate-200">{{ data.nombre }}</span>
                            </div>
                        </template>
                    </Column>

                    <Column field="productos" header="Productos">
                        <template #body="{ data }">
                            <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-[#090D16] text-slate-300 border border-slate-800">
                                {{ data.productos }} producto(s)
                            </span>
                        </template>
                    </Column>

                    <Column header="Acciones" style="width: 120px">
                        <template #body="{ data }">
                            <div class="flex gap-1">
                                <Button icon="pi pi-pencil" rounded text severity="secondary" @click="editarCategoria(data)" />
                                <Button icon="pi pi-trash" rounded text severity="danger" @click="eliminarCategoria(data)" />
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
                        <i class="pi pi-tags text-lg" />
                    </div>
                    <h2 class="text-base font-bold text-white">
                        {{ form.categoria_id ? 'Editar categoría' : 'Nueva categoría' }}
                    </h2>
                </div>
            </template>

            <div class="space-y-4 pt-2">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Nombre</label>
                    <InputText v-model="form.nombre" class="w-full" placeholder="Ej. Bebidas" maxlength="100"
                        @keyup.enter="guardarCategoria" />
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Color</label>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="c in colores" :key="c" type="button" @click="form.color = c"
                            :class="['h-8 w-8 rounded-lg border-2 cursor-pointer transition-transform', form.color === c ? 'border-white scale-110' : 'border-transparent']"
                            :style="{ backgroundColor: c }" :title="c"></button>
                    </div>
                </div>
            </div>

            <template #footer>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800 mt-2">
                    <Button label="Cancelar" text severity="secondary" @click="dialogVisible = false" />
                    <Button label="Guardar" icon="pi pi-check" :loading="saving"
                        class="bg-emerald-600 hover:bg-emerald-500 border-none text-white" @click="guardarCategoria" />
                </div>
            </template>
        </Dialog>
    </div>
</template>
