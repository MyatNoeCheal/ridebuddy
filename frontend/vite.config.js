import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
// Dev proxy: /api -> XAMPP. Adjust the path if your project folder is not htdocs/ridebuddy.
export default defineConfig({
  plugins: [react()],
  server: { port: 5173, proxy: { '/api': { target: 'http://localhost:8080', changeOrigin: true,
    rewrite: (p) => '/ridebuddy/backend/public' + p } } },
});
