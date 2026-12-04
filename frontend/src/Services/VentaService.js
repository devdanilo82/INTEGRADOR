import axios from "axios"

export default {
    get() {
        return axios.get('ventas/get')
    },
    post(data) {
        return axios.post('ventas/post', data)
    },
}