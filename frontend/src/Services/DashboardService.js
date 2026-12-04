import axios from "axios"

export default {
    get(anio = null) {
        return axios.get('dashboard', {
            params: anio ? { anio } : {}
        })
    },
}