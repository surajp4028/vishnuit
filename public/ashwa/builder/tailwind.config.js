/** @type {import('tailwindcss').Config} */
export default {
  important: '.ashwa-builder',
  corePlugins: { preflight: false },
  content: ['./src/**/*.{ts,tsx}'],
  theme: {
    extend: {
      fontFamily: {
        sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
        display: ['Plus Jakarta Sans', 'Inter', 'sans-serif'],
      },
      boxShadow: {
        studio: '0 18px 50px rgba(16, 18, 28, 0.12)',
      },
    },
  },
  plugins: [],
}
