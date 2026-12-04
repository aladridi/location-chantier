import { onMounted, onUnmounted, ref } from 'vue'

const minute = 60_000
const dateFormatter = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium' })

export function useRentalClock() {
    const now = ref(Date.now())
    let timer
    onMounted(() => {
        timer = setInterval(() => { now.value = Date.now() }, minute)
    })
    onUnmounted(() => clearInterval(timer))
    return now
}

export function formatRentalDate(date) {
    return dateFormatter.format(new Date(date.slice(0, 10) + 'T00:00:00'))
}

export function rentalSchedule(rental, now) {
    const savedStatus = { status: rental.status, label: rental.status_label, timing: '' }
    if (rental.status === 'overdue') return { ...savedStatus, timing: 'Retour en retard' }
    if (rental.status !== 'active') return savedStatus

    const start = Date.parse(rental.start_at)
    const end = Date.parse(rental.end_at)
    if (!Number.isFinite(start) || !Number.isFinite(end)) return savedStatus
    if (now >= end) return { status: 'overdue', label: 'En retard', timing: 'Retour en retard' }
    if (now < start) return { status: 'active', label: 'Réservée', timing: `Retrait dans ${formatDuration(start - now)}` }
    return { status: 'active', label: 'En cours', timing: `Temps restant : ${formatDuration(end - now)}` }
}

function formatDuration(milliseconds) {
    const minutes = Math.floor(milliseconds / minute)
    if (minutes < 1) return 'moins d’une minute'
    const hours = Math.floor(minutes / 60)
    const days = Math.floor(hours / 24)
    if (days) return hours % 24 ? `${days} j ${hours % 24} h` : `${days} j`
    if (hours) return minutes % 60 ? `${hours} h ${minutes % 60} min` : `${hours} h`
    return `${minutes} min`
}
