import assert from 'node:assert/strict'
import { test } from 'node:test'
import axios from 'axios'
import { createPinia } from 'pinia'
import { useEquipmentStore } from '../../../public/assets/js/stores/equipment.js'

test('a successful equipment list request clears a previous equipment error', async (t) => {
    const previousAdapter = axios.defaults.adapter
    t.after(() => { axios.defaults.adapter = previousAdapter })

    const equipment = { id: 3, available: true, needs_maintenance: false }
    axios.defaults.adapter = async (config) => {
        if (config.method === 'put') {
            throw new axios.AxiosError('Update rejected', axios.AxiosError.ERR_BAD_REQUEST, config, undefined, {
                status: 400,
                data: { error: 'Une maintenance est nécessaire.' }
            })
        }
        assert.equal(config.url, '/api/equipment')
        return { status: 200, data: { data: [equipment] } }
    }

    const store = useEquipmentStore(createPinia())
    await assert.rejects(store.update(2, { available: true }))
    assert.equal(store.error, 'Une maintenance est nécessaire.')

    await store.fetchAll()

    assert.equal(store.error, null)
    assert.deepEqual(store.equipment, [equipment])
})

test('the equipment list includes records after the first API page', async (t) => {
    const previousAdapter = axios.defaults.adapter
    t.after(() => { axios.defaults.adapter = previousAdapter })

    const equipment = Array.from({ length: 103 }, (_, index) => ({ id: index + 1 }))
    const offsets = []
    axios.defaults.adapter = async (config) => {
        assert.equal(config.url, '/api/equipment')
        const { scope, offset, limit } = config.params
        assert.equal(scope, undefined)
        offsets.push(offset)
        return { status: 200, data: { data: equipment.slice(offset, offset + limit) } }
    }

    const store = useEquipmentStore(createPinia())
    await store.fetchAll()

    assert.deepEqual(offsets, [0, 100])
    assert.deepEqual(store.equipment, equipment)
    assert.equal(store.loading, false)
})
