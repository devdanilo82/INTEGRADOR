import axios from "axios"

export default {
    get() {
        return axios.get('usuario/get')
    },
    post_or_put(data) {
        return axios.post('usuario/post_or_put', data)
    },
    delete(data) {
        return axios.post('usuario/delete', data)
    },
}