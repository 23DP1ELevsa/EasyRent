/**
 * main.js
 *
 * Bootstraps Vuetify and other plugins then mounts the App`
 */

// Composables
import { createApp } from 'vue'

// Plugins
import { registerPlugins } from '@/plugins'
// Components
import App from './App.vue'

// Styles
import './styles/design-system.css'

const app = createApp(App)

registerPlugins(app)

app.mount('#app')

if (import.meta.env.PROD && 'serviceWorker' in navigator) {
  const register = () => import('./pwa/register').then(({ registerPwa }) => registerPwa()).catch(console.error)
  if (document.readyState === 'complete') void register()
  else window.addEventListener('load', register, { once: true })
}
