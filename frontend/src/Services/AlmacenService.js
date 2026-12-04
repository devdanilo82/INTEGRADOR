import axios from "axios"

export default {
    get() {
        return axios.get('almacen/get')
    },
    post_or_put(data) {
        return axios.post('almacen/post_or_put', data)
    },
    delete(data) {
        return axios.post('almacen/delete', data)
    },
}