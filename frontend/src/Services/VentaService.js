import axios from "axios"

export default {
    get(params = {}) {
        return axios.get('ventas/get', { params })
    },
    post(data) {
        return axios.post('ventas/post', data)
    },
    cancelar(data) {
        return axios.post('ventas/cancelar', data)
    },
    ticket(ventaId) {
        return axios.get(`ventas/ticket/${ventaId}`, { responseType: 'blob' })
    },
}
