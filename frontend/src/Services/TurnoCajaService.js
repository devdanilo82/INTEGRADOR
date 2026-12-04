import axios from "axios"

export default {
    actual() {
        return axios.get('turno_caja/actual')
    },
    abrir(data) {
        return axios.post('turno_caja/abrir', data)
    },
    cerrar(data) {
        return axios.post('turno_caja/cerrar', data)
    },
    historial() {
        return axios.get('turno_caja/historial')
    },
}