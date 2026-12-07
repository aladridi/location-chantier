import assert from 'node:assert/strict'
import { test } from 'node:test'
import vue from '@vitejs/plugin-vue'
import { createPinia } from 'pinia'
import { createServer } from 'vite'
import { createSSRApp, h } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createMemoryHistory, createRouter } from 'vue-router'

test('the catalog footer links to real filters and adapts to account access', async () => {
    const vite = await createServer({
        configFile: false,
        plugins: [vue()],
        publicDir: false,
        server: { middlewareMode: true, hmr: false, watch: null }
    })

    try {
        const { default: CatalogFooter } = await vite.ssrLoadModule('/public/assets/js/components/CatalogFooter.vue')
        const { useAuthStore } = await vite.ssrLoadModule('/public/assets/js/stores/auth.js')
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/', alias: '/catalog', name: 'catalog', component: { render: () => null } },
                { path: '/login', name: 'login' },
                { path: '/register', name: 'register' },
                { path: '/account', name: 'account' },
                { path: '/rentals', name: 'rentals' },
                { path: '/equipment', name: 'equipment' }
            ]
        })
        await router.push('/catalog?location=Lyon&category=levage&offset=24')

        const pinia = createPinia()
        const auth = useAuthStore(pinia)
        const categories = [{ slug: 'levage', name: 'Levage' }]
        const renderFooter = () => renderToString(
            createSSRApp({ render: () => h(CatalogFooter, { categories }) }).use(pinia).use(router)
        )

        const guest = await renderFooter()
        const categoryLink = guest.match(/<a [^>]*href="\/catalog\?category=levage#catalog-results-title"[^>]*>/)?.[0]
        assert.match(categoryLink ?? '', /aria-current="true"/)
        assert.match(guest, /href="\/catalog#catalog-results-title"/)
        assert.match(guest, /href="\/catalog\?location=Lyon&amp;category=levage&amp;offset=24#catalog-location"/)
        assert.match(guest, /href="\/login\?redirect=/)
        assert.match(guest, /href="\/register\?redirect=/)

        auth.isAuthenticated = true
        const renter = await renderFooter()
        assert.match(renter, /href="\/account"/)
        assert.match(renter, /href="\/rentals"[^>]*>Mes locations</)
        assert.doesNotMatch(renter, /href="\/(login|register|equipment)/)

        auth.user = { has_equipment: true }
        const owner = await renderFooter()
        assert.match(owner, /href="\/rentals"[^>]*>Locations</)
        assert.match(owner, /href="\/equipment"/)
    } finally {
        await vite.close()
    }
})
