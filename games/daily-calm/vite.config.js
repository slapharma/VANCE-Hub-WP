import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// The build goes into the theme folder. The folder name stays "pacman-vance".
export default defineConfig({
  base: './',
  plugins: [react()],
  build: {
    outDir: '../../wp-content/themes/vance-health-hub/assets/games/pacman-vance',
    emptyOutDir: true,
    sourcemap: false,
  },
});
