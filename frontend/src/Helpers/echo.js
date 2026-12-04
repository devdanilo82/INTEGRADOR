import Echo from 'laravel-echo'
import Pusher from 'pusher-js'

window.Pusher = Pusher

const echo = new Echo({
    broadcaster: 'pusher',
    key: 'aaaea1775d0b15871616',
    cluster: 'us2',
    forceTLS: true
})

export default echo