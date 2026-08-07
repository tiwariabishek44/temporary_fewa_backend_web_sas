import { defineConfig } from 'vitest/config';

// Deliberately a SEPARATE config from vite.config.js: the laravel-vite-plugin
// there resolves Blade/PHP asset paths and has no business running in a unit
// test process. Vitest picks vitest.config.js over vite.config.js automatically.
export default defineConfig({
    test: {
        environment: 'jsdom',
        include: ['tests/js/**/*.test.js'],
        globals: false,
    },
});
