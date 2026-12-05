// Điểm khởi động của ứng dụng Vue.
import 'bootstrap/dist/css/bootstrap.min.css'
import './styles/tokens.css'
import './styles/motion.css'
import { createApp } from 'vue'
import { createPinia } from 'pinia'

import App from './App.vue'
import router from './router'

const app = createApp(App)

app.use(createPinia())
app.use(router)

app.mount('#app')
