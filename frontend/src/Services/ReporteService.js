import axios from "axios"

export default {
    get(tipo, params = {}) {
        return axios.get(`reportes/${tipo}`, { params })
    },
    excel(tipo, params = {}) {
        return axios.get(`reportes/${tipo}`, { params: { ...params, formato: 'excel' }, responseType: 'blob' })
    },
}
