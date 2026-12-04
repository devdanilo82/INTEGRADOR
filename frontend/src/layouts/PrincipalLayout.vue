<template>
    <div class="min-h-screen flex bg-[#090D16] text-slate-100 font-sans">
        <aside :class="[
            'relative flex flex-col bg-[#0F1624] border-r border-slate-800/80 transition-all duration-300 ease-in-out z-20',
            collapsed ? 'w-[80px]' : 'w-[260px]'
        ]">
            <div class="h-20 flex items-center justify-center px-5 border-b border-slate-800/80">
                <div class="flex items-center gap-3 w-full" :class="collapsed ? 'justify-center' : 'justify-start'">
                    <div
                        class="h-10 w-10 min-w-[40px] rounded-xl bg-gradient-to-br from-emerald-500 to-emerald-700 flex items-center justify-center shadow-lg shadow-emerald-950/60">
                        <i class="pi pi-shopping-cart text-white text-lg"></i>
                    </div>
                    <span v-if="!collapsed" class="text-lg font-bold text-white tracking-tight whitespace-nowrap">
                        Ventas
                    </span>
                </div>
            </div>

            <nav class="flex-1 px-3 py-5 space-y-1.5 overflow-y-auto">
                <button v-for="item in menu" :key="item.name" @click="go(item.name)" :class="[
                    'w-full flex items-center gap-3 px-3 py-3 rounded-xl text-sm font-medium transition-all duration-200 cursor-pointer',
                    collapsed ? 'justify-center' : 'justify-start',
                    isActive(item.name)
                        ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 shadow-sm'
                        : 'text-slate-400 border border-transparent hover:bg-slate-800/60 hover:text-slate-100'
                ]" :title="collapsed ? item.label : ''">
                    <i :class="[
                        'pi',
                        item.icon,
                        'text-lg transition-colors',
                        isActive(item.name) ? 'text-emerald-400' : 'text-slate-500'
                    ]"></i>
                    <span v-if="!collapsed" class="whitespace-nowrap">
                        {{ item.label }}
                    </span>
                </button>
            </nav>

            <div class="p-3 border-t border-slate-800/80">
                <button @click="collapsed = !collapsed"
                    class="w-full flex items-center justify-center p-3 rounded-xl text-slate-500 hover:bg-slate-800/60 hover:text-slate-200 transition-colors cursor-pointer"
                    :title="collapsed ? 'Expandir menú' : 'Colapsar menú'">
                    <i class="pi transition-transform duration-300"
                        :class="collapsed ? 'pi-angle-double-right' : 'pi-angle-double-left'"></i>
                </button>
            </div>
        </aside>

        <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
            <header
                class="h-20 bg-[#0F1624]/80 backdrop-blur-md border-b border-slate-800/80 flex items-center justify-between px-6 sm:px-8 sticky top-0 z-10">
                <h1 class="text-lg sm:text-xl font-bold text-white tracking-tight">
                    {{ pageTitle }}
                </h1>

                <div class="flex items-center gap-4">
                    <div class="flex items-center gap-3">
                        <div class="text-right hidden sm:block">
                            <p class="text-sm font-semibold text-slate-100 leading-tight">
                                {{ userStore.user.nombre_usuario }}
                            </p>
                            <span v-if="userStore.user.uid"
                                class="inline-flex items-center gap-1 text-[11px] font-mono text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 px-1.5 py-0.5 rounded mt-0.5">
                                <i class="pi pi-id-card text-[10px]"></i>
                                {{ userStore.user.uid }}
                            </span>
                        </div>

                        <div
                            class="h-9 w-9 rounded-full bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center text-emerald-400 font-bold text-sm overflow-hidden shrink-0">
                            <img
                                v-if="avatarSrc && !avatarError"
                                :src="avatarSrc"
                                :alt="userStore.user.nombre_usuario || 'Usuario'"
                                class="h-full w-full object-cover"
                                @error="avatarError = true"
                            />
                            <span v-else>
                                {{ userStore.user.nombre_usuario?.charAt(0).toUpperCase() || 'U' }}
                            </span>
                        </div>
                    </div>

                    <div class="h-6 w-px bg-slate-800"></div>

                    <button @click="logout"
                        class="flex items-center justify-center h-9 w-9 text-slate-400 hover:text-rose-400 hover:bg-rose-500/10 border border-transparent hover:border-rose-500/20 rounded-xl transition-all cursor-pointer"
                        title="Cerrar sesión">
                        <i class="pi pi-sign-out text-base"></i>
                    </button>
                </div>
            </header>

            <main class="flex-1 overflow-auto p-6 sm:p-8">
                <div class="max-w-7xl mx-auto">
                    <router-view v-slot="{ Component }">
                        <transition name="fade" mode="out-in">
                            <component :is="Component" />
                        </transition>
                    </router-view>
                </div>
            </main>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import menu from '@/Layouts/menu'
import { useUserStore } from '@/stores/UserStore'
import { getFotoPerfilUrl } from '@/Helpers/fotoPerfil'

const router = useRouter()
const route = useRoute()
const userStore = useUserStore()

const collapsed = ref(true)
const avatarError = ref(false)

const avatarSrc = computed(() => getFotoPerfilUrl(userStore.user?.foto_perfil))

watch(() => userStore.user?.foto_perfil, () => {
    avatarError.value = false
})

const go = (name) => {
    router.push({ name })
}

const logout = () => {
    userStore.destroy()
}

const isActive = (name) => route.name === name

const pageTitle = computed(() => {
    const current = menu.find(m => m.name === route.name)
    return current?.label || 'Panel'
})
</script>