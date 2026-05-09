import { defineConfig } from 'vite';
import { resolve } from 'path';

export default defineConfig({
    root: 'assets/src',
    base: '/wp-content/themes/vinspe/assets/dist/',
    build: {
        outDir: resolve(__dirname, 'assets/dist'),
        emptyOutDir: true,
        manifest: true,
        rollupOptions: {
            input: {
                main: resolve(__dirname, 'assets/src/js/main.js'),
                style: resolve(__dirname, 'assets/src/css/main.css'),
            },
            output: {
                entryFileNames: 'js/[name]-[hash].js',
                chunkFileNames: 'js/[name]-[hash].js',
                assetFileNames: (assetInfo) => {
                    if (/\.css$/.test(assetInfo.name ?? '')) {
                        return 'css/[name]-[hash][extname]';
                    }
                    if (/\.(png|jpe?g|gif|svg|webp|ico)$/.test(assetInfo.name ?? '')) {
                        return 'images/[name]-[hash][extname]';
                    }
                    if (/\.(woff2?|eot|ttf|otf)$/.test(assetInfo.name ?? '')) {
                        return 'fonts/[name]-[hash][extname]';
                    }
                    return 'assets/[name]-[hash][extname]';
                },
            },
        },
    },
    css: {
        postcss: {
            plugins: [],
        },
    },
    server: {
        port: 5173,
        strictPort: true,
        origin: 'http://localhost:5173',
    },
});
