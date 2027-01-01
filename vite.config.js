import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({
            // doc-shrink-page = ย่อไฟล์บัตรในหน้าลิงก์ Blade (/p/, ลิงก์รับข้อมูล, พาสปอร์ต)
            // intake-pin-page = แผนที่ปักหมุดจุดรับในหน้าลิงก์รับข้อมูล (/r/, /g/)
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/doc-shrink-page.js', 'resources/js/intake-pin-page.js'],
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            '@': '/resources/js',
        },
    },
    build: {
        rollupOptions: {
            output: {
                // Split heavy, rarely-changing vendor libs into their own
                // cacheable chunks. The admin-only editors (tiptap, cropperjs)
                // are only pulled in by lazy admin routes, so customers never
                // download them.
                //
                // ใช้ codeSplitting.groups + priority (rolldown) แทน manualChunks เดิม:
                // manualChunks ของ rolldown ดึง dependency ของกลุ่มตามไปด้วย (includeDependenciesRecursively)
                // กลุ่ม editor จึงกลืน @vue/runtime-core ที่ @tiptap/vue-3 ใช้ไปด้วย แล้ว app ต้อง import
                // chunk editor 490 kB ทุกหน้า ส่วน includes('/vue/') ก็ไปจับ @sentry/vue เข้า chunk vue
                // กลุ่ม vue จึงต้องจับชื่อแพ็กเกจตรง ๆ และ priority สูงสุด
                codeSplitting: {
                    groups: [
                        { name: 'vue', priority: 40, test: /node_modules[\\/](?:@vue[\\/][^\\/]+|vue|vue-router|pinia|vue-demi|@unhead[\\/][^\\/]+|unhead|hookable)[\\/]/ },
                        { name: 'realtime', priority: 30, test: /node_modules[\\/](?:laravel-echo|pusher-js)[\\/]/ },
                        { name: 'swal', priority: 30, test: /node_modules[\\/]sweetalert2[\\/]/ },
                        { name: 'editor', priority: 20, test: /node_modules[\\/](?:@tiptap[\\/]|prosemirror-|cropperjs[\\/]|linkifyjs[\\/]|orderedmap[\\/]|rope-sequence[\\/]|w3c-keyname[\\/])/ },
                    ],
                },
            },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
