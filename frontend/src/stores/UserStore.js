import { ref } from 'vue'
import { defineStore } from 'pinia'
import axios from 'axios'

export const useUserStore = defineStore('user', () => {
    const user = ref({
        usuario_id: null,
        token: '',
        nombre_usuario: '',
        uid: '',
        foto_perfil: '',
        isLogged: false,
        permisos: []
    })

    const loadUserData = () => {
        const local = localStorage.getItem('user')

        if (local) {
            user.value = JSON.parse(local)
            user.value.isLogged = true

            axios.defaults.headers.common["Token"] = user.value.token
        }
    }

    const editUserData = (data = {}) => {
        user.value = {
            ...user.value,
            ...data
        }
        localStorage.setItem('user', JSON.stringify(user.value))
    }

    const createUserData = (data) => {
        user.value = data
        user.value.isLogged = true
        axios.defaults.headers.common["Token"] = user.value.token
        localStorage.setItem('user', JSON.stringify(data))
    }

    const destroy = () => {
        window.location.reload()
        localStorage.removeItem('user')
        user.value = {
            usuario_id: null,
            token: '',
            nombre_usuario: '',
            uid: '',
            foto_perfil: '',
            isLogged: false,
            permisos: []
        }

        axios.defaults.headers.common["Token"] = ''
    }

    return {
        user,
        loadUserData,
        createUserData,
        editUserData,
        destroy
    }
})