import axios from "axios"

export default {
    get() {
        return axios.get('concepto/get')
    },
    post_or_put(data) {
        return axios.post('concepto/post_or_put', data)
    },
    delete(data) {
        return axios.post('concepto/delete', data)
    },
}