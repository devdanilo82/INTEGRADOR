import axios from "axios"

export default {
    // Público: estaciones activas para la pantalla de login
    get() {
        return axios.get('estaciones')
    },
    // Administración (requiere permiso ESTACIONES)
    listar() {
        return axios.get('estacion/listar')
    },
    post_or_put(data) {
        return axios.post('estacion/post_or_put', data)
    },
    delete(data) {
        return axios.post('estacion/delete', data)
    },
}
