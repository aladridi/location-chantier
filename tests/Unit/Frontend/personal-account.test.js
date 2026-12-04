import assert from 'node:assert/strict'
import { test } from 'node:test'
import { authDestination } from '../../../public/assets/js/authNavigation.js'
import { rentalSchedule } from '../../../public/assets/js/rentalTiming.js'

test('the default sign-in destination depends on access to management', () => {
    assert.deepEqual(authDestination(null, { isAdmin: false, managesEquipment: false }), { name: 'account' })
    assert.deepEqual(authDestination(null, { isAdmin: false, managesEquipment: true }), { name: 'equipment' })
    assert.deepEqual(authDestination(null, { isAdmin: true, managesEquipment: true }), { name: 'dashboard' })
    assert.equal(authDestination('/catalog/5', { isAdmin: false, managesEquipment: false }), '/catalog/5')
})

test('personal rentals show pickup, remaining time and lateness against the rental timezone', () => {
    const rental = {
        status: 'active', status_label: 'Réservée',
        start_at: '2026-12-04T10:00:00+01:00', end_at: '2026-12-05T10:00:00+01:00'
    }

    assert.equal(rentalSchedule(rental, Date.parse('2026-12-04T08:30:00Z')).timing, 'Retrait dans 30 min')
    assert.deepEqual(rentalSchedule(rental, Date.parse('2026-12-04T09:30:00Z')), {
        status: 'active', label: 'En cours', timing: 'Temps restant : 23 h 30 min'
    })
    assert.deepEqual(rentalSchedule(rental, Date.parse('2026-12-05T09:00:00Z')), {
        status: 'overdue', label: 'En retard', timing: 'Retour en retard'
    })
    for (const status of ['pending', 'returned', 'cancelled']) {
        assert.equal(rentalSchedule({ ...rental, status }, Date.parse('2026-12-04T09:30:00Z')).timing, '')
    }
})
