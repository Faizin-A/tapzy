import { createApp } from 'vue';
import App from './App.vue';
import router from './router';
import { createRealtimeClient } from '../realtime/client';

createApp(App)
    .use(router)
    .provide('realtime', createRealtimeClient())
    .mount('#merchant-app');
