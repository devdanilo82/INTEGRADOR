import axios from "axios"

export default {
    actualizar(data) {
        return axios.post('presencia/actualizar', data)
    },
}