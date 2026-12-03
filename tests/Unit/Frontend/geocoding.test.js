import assert from 'node:assert/strict'
import { test } from 'node:test'
import axios from 'axios'
import { findPlaces } from '../../../public/assets/js/api/geocoding.js'

test('geocoding keeps the locality name and maps GeoJSON coordinates in Leaflet order', async (t) => {
    const previousAdapter = axios.defaults.adapter
    t.after(() => { axios.defaults.adapter = previousAdapter })

    const request = new AbortController()
    axios.defaults.adapter = async (config) => {
        assert.equal(config.params.get('q'), 'Tun')
        assert.equal(config.signal, request.signal)
        return { status: 200, data: { features: [
            { properties: { name: 'Tunis', city: 'Tunis', country: 'Tunisie', osm_type: 'R', osm_id: 1 }, geometry: { coordinates: [10.185, 36.8] } },
            { properties: { name: 'Invalide' }, geometry: { coordinates: [10, 95] } }
        ] } }
    }

    assert.deepEqual(await findPlaces('Tun', request.signal), [
        { id: 'R-1-10.185-36.8', name: 'Tunis', context: 'Tunisie', latitude: 36.8, longitude: 10.185 }
    ])
})
