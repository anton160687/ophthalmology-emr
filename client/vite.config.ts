import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';

export default defineConfig(({ command }) => ({
  plugins: [react()],
  base: command === 'build' ? '/app/' : '/',
  build: { outDir: '../public/app', emptyOutDir: true },
  server: { proxy: { '/api': 'http://127.0.0.1:8080' } },
}));
