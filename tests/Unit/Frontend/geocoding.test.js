import assert from 'node:assert/strict'
import { test } from 'node:test'
import axios from 'axios'
import { findAddressAt, findAddresses, findPlaces } from '../../../public/assets/js/api/geocoding.js'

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

test('pickup geocoding returns a formatted address and uses the selected point for reverse lookup', async (t) => {
    const previousAdapter = axios.defaults.adapter
    t.after(() => { axios.defaults.adapter = previousAdapter })

    const request = new AbortController()
    axios.defaults.adapter = async (config) => {
        assert.equal(config.signal, request.signal)
        const path = new URL(config.url).pathname
        if (path === '/reverse') {
            assert.equal(config.params.get('lat'), '36.8')
            assert.equal(config.params.get('lon'), '10.185')
        } else {
            assert.equal(path, '/api/')
            assert.equal(config.params.get('q'), '14 avenue de Paris Tunis')
            assert.equal(config.params.has('layer'), false)
        }
        return { status: 200, data: { features: [
            {
                properties: { street: 'Avenue de Paris', housenumber: '14', postcode: '1001', city: 'Tunis', country: 'Tunisie' },
                geometry: { coordinates: [10.185, 36.8] }
            },
            { properties: { name: 'Invalide' }, geometry: { coordinates: [190, 36.8] } }
        ] } }
    }

    const address = '14 Avenue de Paris, 1001 Tunis, Tunisie'
    const point = { latitude: 36.8, longitude: 10.185 }
    assert.deepEqual(await findAddresses('14 avenue de Paris Tunis', request.signal), [{ address, ...point }])
    assert.equal(await findAddressAt(point, request.signal), address)
})
