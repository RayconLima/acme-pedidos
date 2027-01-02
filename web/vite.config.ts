import react from '@vitejs/plugin-react'
import { defineConfig } from 'vitest/config'

export default defineConfig({
  plugins: [react()],
  server: {
    proxy: {
      '/api/products': {
        target: 'http://localhost:8989',
        changeOrigin: true,
      },
      '/api/notifications': {
        target: 'http://localhost:8993',
        changeOrigin: true,
      },
      '/api': {
        target: 'http://localhost:8990',
        changeOrigin: true,
      },
    },
  },
  test: {
    environment: 'jsdom',
    setupFiles: ['./src/test/setup.ts'],
    restoreMocks: true,
  },
})
