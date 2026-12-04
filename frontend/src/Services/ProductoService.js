import axios from "axios"

export default {
    get() {
        return axios.get('producto/get')
    },
    post_or_put(data) {
        return axios.post('producto/post_or_put', data)
    },
    delete(data) {
        return axios.post('producto/delete', data)
    },
}