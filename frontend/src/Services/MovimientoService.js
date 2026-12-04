import axios from "axios"

export default {
    get() {
        return axios.get('movimiento/get')
    },
    stock(params) {
        return axios.get('movimiento/stock', { params })
    },
    conceptos() {
        return axios.get('movimiento/conceptos')
    },
    registrar(data) {
        return axios.post('movimiento/registrar', data)
    },
}