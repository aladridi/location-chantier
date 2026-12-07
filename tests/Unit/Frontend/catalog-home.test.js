import assert from 'node:assert/strict'
import { test } from 'node:test'
import vue from '@vitejs/plugin-vue'
import { createPinia } from 'pinia'
import { createServer } from 'vite'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createMemoryHistory, createRouter } from 'vue-router'

test('the rental guide appears on the catalog home and stays out of search results', async () => {
    const vite = await createServer({
        configFile: false,
        plugins: [vue()],
        publicDir: false,
        server: { middlewareMode: true, hmr: false, ws: false, watch: null }
    })

    try {
        const { default: CatalogList } = await vite.ssrLoadModule('/public/assets/js/components/CatalogList.vue')
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/', alias: '/catalog', name: 'catalog', component: CatalogList },
                { path: '/login', name: 'login' },
                { path: '/register', name: 'register' }
            ]
        })
        const renderCatalogAt = async (path) => {
            await router.push(path)
            return renderToString(createSSRApp(CatalogList).use(createPinia()).use(router))
        }

        assert.match(await renderCatalogAt('/'), /id="rental-guide-title"/)
        assert.match(await renderCatalogAt('/catalog'), /id="rental-guide-title"/)
        assert.doesNotMatch(await renderCatalogAt('/catalog?category=levage'), /id="rental-guide-title"/)
        assert.doesNotMatch(await renderCatalogAt('/catalog?offset=24'), /id="rental-guide-title"/)
    } finally {
        await vite.close()
    }
})
