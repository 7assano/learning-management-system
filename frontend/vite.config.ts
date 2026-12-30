import { fileURLToPath } from 'node:url';

import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { defineConfig } from 'vitest/config';

// Vite turns `changeOrigin` on when the target is a plain string. It must stay
// off: Laravel builds pagination links from the original Host.
const laravel = {
  target: process.env.API_PROXY_TARGET ?? 'http://localhost:8080',
  changeOrigin: false,
};

export default defineConfig({
  plugins: [react(), tailwindcss()],
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
  server: {
    // Sanctum gives sessions to localhost:5173 only, so another host or port
    // would load the pages but never log in.
    host: 'localhost',
    port: 5173,
    strictPort: true,
    proxy: {
      '/api': laravel,
      '/sanctum': laravel,
    },
  },
  test: {
    environment: 'jsdom',
    restoreMocks: true,
    setupFiles: './src/test/setup.ts',
  },
});
