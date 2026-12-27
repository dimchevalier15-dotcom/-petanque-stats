import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { defineConfig } from 'vite'
import type { Connect, Plugin } from 'vite'
import vue from '@vitejs/plugin-vue'

const packageJson = JSON.parse(
  readFileSync(resolve(__dirname, 'package.json'), 'utf-8'),
) as { version: string }

// Mirrors nginx.prod.conf: the landing pages are static files in dev and preview too.
const landingPages: Record<string, string> = {
  '/': '/landing/index.html',
  '/en': '/landing/en/index.html',
  '/en/': '/landing/en/index.html',
  '/sk': '/landing/sk/index.html',
  '/sk/': '/landing/sk/index.html',
}

const serveLandingPage: Connect.NextHandleFunction = (request, _response, next) => {
  const page = landingPages[request.url?.split('?')[0] ?? '']
  if (page) {
    request.url = page
  }
  next()
}

const landingPage: Plugin = {
  name: 'landing-page',
  configureServer(server) {
    server.middlewares.use(serveLandingPage)
  },
  configurePreviewServer(server) {
    server.middlewares.use(serveLandingPage)
  },
}

export default defineConfig({
  plugins: [vue(), landingPage],
  optimizeDeps: {
    include: ['jspdf', 'jspdf-autotable'],
  },
  define: {
    'import.meta.env.VITE_APP_VERSION': JSON.stringify(packageJson.version),
  },
  server: {
    host: '0.0.0.0',
    port: 5173,

    allowedHosts: [
      'petanque.liegermaster.fr',
    ],

    hmr: false,

    proxy: {
      '/api': {
        target: 'http://api:8000',
        changeOrigin: true,
      },
    },
  },
})
