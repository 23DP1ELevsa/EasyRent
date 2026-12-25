import { writeFile } from 'node:fs/promises'
import { resolve } from 'node:path'
import { fileURLToPath, URL } from 'node:url'
import Vue from '@vitejs/plugin-vue'
// Plugins
import Components from 'unplugin-vue-components/vite'
import VueRouter from 'unplugin-vue-router/vite'
// Utilities
import { defineConfig, loadEnv } from 'vite'

import { VitePWA } from 'vite-plugin-pwa'
import Vuetify, { transformAssetUrls } from 'vite-plugin-vuetify'

const shellAssets = new Set()
const offlineShell = {
  name: 'easyrent-offline-shell',
  apply: 'build',
  async writeBundle ({ dir }, bundle) {
    const manifest = JSON.parse(bundle['.vite/manifest.json'].source)
    shellAssets.clear()
    const visited = new Set()
    function include (key) {
      if (visited.has(key)) return
      visited.add(key)
      const chunk = manifest[key]
      if (!chunk) throw new Error(`Missing Vite manifest entry: ${key}`)
      shellAssets.add(chunk.file)
      for (const css of chunk.css ?? []) shellAssets.add(css)
      for (const dependency of chunk.imports ?? []) include(dependency)
    }
    include('index.html')
    include('src/pages/index.vue')
    await writeFile(resolve(dir, 'offline.html'), bundle['index.html'].source)
  },
}

const config = {
  build: { manifest: true },
  plugins: [
    VueRouter(),
    Vue({
      template: { transformAssetUrls },
    }),
    // https://github.com/vuetifyjs/vuetify-loader/tree/master/packages/vite-plugin#readme
    Vuetify({
      autoImport: true,
      styles: {
        configFile: 'src/styles/settings.scss',
      },
    }),
    Components(),
    offlineShell,
    VitePWA({
      // Let the current worker finish serving open tabs, including payment and document forms.
      registerType: 'prompt',
      includeAssets: ['favicon.ico', 'masked-icon.svg', 'pwa-192x192.png', 'pwa-512x512.png'],
      manifest: {
        name: 'EasyRent',
        short_name: 'EasyRent',
        description: 'Transporta nomas platforma ar karti, filtriem un rezervācijām.',
        theme_color: '#00a768',
        background_color: '#f8fbf9',
        display: 'standalone',
        orientation: 'portrait',
        start_url: '/',
        scope: '/',
        icons: [
          {
            src: 'pwa-192x192.png',
            sizes: '192x192',
            type: 'image/png',
          },
          {
            src: 'pwa-512x512.png',
            sizes: '512x512',
            type: 'image/png',
          },
          {
            src: 'pwa-512x512.png',
            sizes: '512x512',
            type: 'image/png',
            purpose: 'maskable',
          },
        ],
      },
      workbox: {
        navigateFallback: null,
        globPatterns: ['offline.html', 'assets/*.{js,css}'],
        manifestTransforms: [entries => ({
          manifest: entries.filter(({ url }) => url === 'offline.html' || shellAssets.has(url)),
          warnings: [],
        })],
        runtimeCaching: [
          {
            urlPattern: ({ request, url, sameOrigin }) => sameOrigin && request.mode === 'navigate'
              && !/^\/(?:api|oauth|sanctum|auth|verify-email|forgot-password|reset-password)(?:\/|$)/.test(url.pathname),
            handler: 'NetworkOnly',
            options: { precacheFallback: { fallbackURL: '/offline.html' } },
          },
          {
            urlPattern: ({ request, url, sameOrigin }) => sameOrigin
              && ['script', 'style', 'font', 'image'].includes(request.destination)
              && /^\/assets\/.+-[\w-]{8}\.[\w]+$/.test(url.pathname),
            handler: 'CacheFirst',
            options: {
              cacheName: 'easyrent-static-assets',
              cacheableResponse: { statuses: [200] },
              expiration: { maxEntries: 100, maxAgeSeconds: 30 * 24 * 60 * 60 },
            },
          },
        ],
      },
      devOptions: {
        enabled: false,
      },
    }),
  ],
  optimizeDeps: {
    exclude: [
      'vuetify',
      'vue-router',
      'unplugin-vue-router/runtime',
      'unplugin-vue-router/data-loaders',
      'unplugin-vue-router/data-loaders/basic',
    ],
  },
  define: { 'process.env': {} },
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('src', import.meta.url)),
    },
    extensions: [
      '.js',
      '.json',
      '.jsx',
      '.mjs',
      '.ts',
      '.tsx',
      '.vue',
    ],
  },
  server: {
    port: 3000,
  },
}

export default defineConfig(({ mode }) => {
  const { VITE_API_BASE_URL } = loadEnv(mode, process.cwd())
  const proxy = VITE_API_BASE_URL
    ? Object.fromEntries(['/api', '/oauth', '/sanctum'].map(prefix => [
        prefix, { target: VITE_API_BASE_URL, changeOrigin: true },
      ]))
    : undefined

  return {
    ...config,
    server: { ...config.server, proxy },
    preview: { proxy },
  }
})
