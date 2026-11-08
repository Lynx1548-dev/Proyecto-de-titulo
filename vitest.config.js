import react from '@vitejs/plugin-react';
import { defineConfig } from 'vitest/config';

export default defineConfig({
    plugins: [react()],
    test: {
        environment: 'jsdom',
        coverage: {
            include: ['resources/js/Components/FilterCard.jsx'],
            reporter: ['text', 'lcov'],
            reportsDirectory: 'coverage/reports',
        },
    },
});
