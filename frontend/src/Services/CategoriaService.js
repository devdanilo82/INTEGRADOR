import axios from "axios"

export default {
    get() {
        return axios.get('categoria/get')
    },
    post_or_put(data) {
        return axios.post('categoria/post_or_put', data)
    },
    delete(data) {
        return axios.post('categoria/delete', data)
    },
}
