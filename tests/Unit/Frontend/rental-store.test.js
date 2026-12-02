import assert from 'node:assert/strict'
import { test } from 'node:test'
import axios from 'axios'
import { createPinia } from 'pinia'
import { useRentalStore } from '../../../public/assets/js/stores/rental.js'

test('a successful rental list request clears the previous session error', async (t) => {
    const previousAdapter = axios.defaults.adapter
    t.after(() => { axios.defaults.adapter = previousAdapter })

    let authenticated = false
    const rental = { id: 1 }
    axios.defaults.adapter = async (config) => {
        assert.equal(config.url, '/api/rentals')
        if (!authenticated) {
            throw new axios.AxiosError('Request failed with status code 401', axios.AxiosError.ERR_BAD_REQUEST, config, undefined, {
                status: 401,
                data: { error: 'Non authentifié' }
            })
        }
        return { status: 200, data: { data: [rental] } }
    }

    const store = useRentalStore(createPinia())
    await store.fetchAll()
    assert.match(store.error, /session a expiré/)

    authenticated = true
    await store.fetchAll()

    assert.equal(store.error, null)
    assert.deepEqual(store.rentals, [rental])
})
